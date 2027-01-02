<?php

namespace App\Http\Controllers\Api;

use Acme\EventContracts\Events\PedidoCancelado;
use Acme\EventContracts\Events\PedidoCriado;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderServiceStatus;
use App\Models\OutboxEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    private const MAX_TOTAL_CENTS = 9_999_999_999;

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('busca', ''));
        $query = Order::with(['items', 'client'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $pattern = '%' . mb_strtolower($search) . '%';
            $query->where(function ($orders) use ($pattern): void {
                $orders->whereRaw('LOWER(reference) LIKE ?', [$pattern])
                    ->orWhereHas('client', fn ($clients) => $clients->whereRaw('LOWER(name) LIKE ?', [$pattern]))
                    ->orWhereHas('items', fn ($items) => $items->whereRaw('LOWER(product_name) LIKE ?', [$pattern]));
            });
        }

        return OrderResource::collection($query->paginate(20)->appends($request->query()))->response();
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'items' => array_map(
                static fn ($item) => is_array($item) && is_string($item['product_name'] ?? null)
                    ? [...$item, 'product_name' => trim($item['product_name'])]
                    : $item,
                is_array($request->input('items')) ? $request->input('items') : []
            ),
        ]);

        $validated = $request->validate([
            'client_id' => ['required', 'uuid', Rule::exists('clients', 'id')->where('is_active', true)],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:product_id,product_name,quantity,unit_price'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.product_name' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
        ]);

        $totalCents = 0;
        $items = [];

        foreach ($validated['items'] as $item) {
            $unitPriceCents = (int) round((float) $item['unit_price'] * 100);
            $remainingCents = self::MAX_TOTAL_CENTS - $totalCents;

            if ($unitPriceCents > intdiv($remainingCents, $item['quantity'])) {
                throw ValidationException::withMessages([
                    'items' => 'The order total exceeds the supported amount.',
                ]);
            }

            $totalCents += $unitPriceCents * $item['quantity'];
            $items[] = [
                'product_id' => $item['product_id'],
                'product_name' => trim($item['product_name']),
                'quantity' => (int) $item['quantity'],
                'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
            ];
        }

        $orderId = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $correlationId = (string) Str::uuid();
        $reference = 'AC-' . (string) Str::ulid();
        $totalAmount = number_format($totalCents / 100, 2, '.', '');

        $order = DB::transaction(function () use (
            $validated,
            $items,
            $orderId,
            $reference,
            $eventId,
            $correlationId,
            $totalCents,
            $totalAmount
        ) {
            $order = Order::create([
                'id' => $orderId,
                'reference' => $reference,
                'client_id' => $validated['client_id'],
                'status' => 'CREATED',
                'total_amount' => $totalAmount,
            ]);

            foreach ($items as $item) {
                OrderItem::create([
                    'id' => (string) Str::uuid(),
                    'order_id' => $orderId,
                    ...$item,
                ]);
            }

            $eventItems = array_map(
                static fn (array $item): array => [
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                ],
                $items
            );

            $event = new PedidoCriado(
                eventId: $eventId,
                correlationId: $correlationId,
                source: 'ms-orders',
                target: '*',
                occurredAt: now()->toIso8601String(),
                pedidoId: $orderId,
                clienteId: $validated['client_id'],
                valorTotal: $totalCents / 100,
                itens: $eventItems,
                pedidoReferencia: $reference
            );

            OutboxEvent::create([
                'id' => $eventId,
                'aggregate_id' => $orderId,
                'event_type' => $event->eventType(),
                'payload' => $event->toArray(),
            ]);

            return $order->load(['items', 'client']);
        });

        return OrderResource::make($order)->response()->setStatusCode(201);
    }

    public function show(string $order): OrderResource
    {
        return OrderResource::make(Order::with(['items', 'client'])->findOrFail($order));
    }

    public function cancel(Request $request, string $order): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        [$orderModel, $statusCode, $error] = DB::transaction(function () use ($order, $validated): array {
            $orderModel = Order::query()->whereKey($order)->lockForUpdate()->firstOrFail();
            $shippingStatus = OrderServiceStatus::query()
                ->where('order_id', $orderModel->id)
                ->where('service', 'shipping')
                ->value('status');

            if (in_array($shippingStatus, ['shipped', 'delivered'], true)) {
                return [null, 409, 'Pedido não pode ser cancelado após o despacho.'];
            }

            if ($orderModel->status === 'CANCELLING') {
                return [$orderModel->load(['items', 'client']), 202, null];
            }

            if ($orderModel->status === 'CANCELLED') {
                return [$orderModel->load(['items', 'client']), 200, null];
            }

            if ($orderModel->status === 'CANCELLATION_FAILED') {
                return [null, 409, 'Cancelamento requer intervenção manual devido a uma compensação incompleta.'];
            }

            if (! is_string($orderModel->client_id)) {
                return [null, 409, 'Pedido sem cliente vinculado não pode ser cancelado.'];
            }

            $orderModel->load('items');
            $reason = trim($validated['reason'] ?? '');
            if ($reason === '') {
                $reason = 'Cancelamento solicitado pelo cliente.';
            }

            $event = new PedidoCancelado(
                eventId: (string) Str::uuid(),
                correlationId: $orderModel->id,
                source: 'ms-orders',
                target: '*',
                occurredAt: now()->toISOString(),
                pedidoId: $orderModel->id,
                clienteId: $orderModel->client_id,
                valorTotal: (float) $orderModel->total_amount,
                itens: $orderModel->items->map(static fn (OrderItem $item): array => [
                    'product_id' => $item->product_id,
                    'quantity' => (int) $item->quantity,
                ])->all(),
                motivo: $reason
            );

            $orderModel->status = 'CANCELLING';
            $orderModel->save();

            OutboxEvent::create([
                'id' => $event->eventId(),
                'aggregate_id' => $orderModel->id,
                'event_type' => $event->eventType(),
                'payload' => $event->toArray(),
            ]);

            return [$orderModel->load(['items', 'client']), 202, null];
        });

        if ($error !== null) {
            return response()->json(['message' => $error], $statusCode);
        }

        return OrderResource::make($orderModel)->response()->setStatusCode($statusCode);
    }
}
