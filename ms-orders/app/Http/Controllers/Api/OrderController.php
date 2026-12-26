<?php

namespace App\Http\Controllers\Api;

use Acme\EventContracts\Events\PedidoCriado;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderItem;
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

    public function index(): JsonResponse
    {
        return OrderResource::collection(
            Order::with(['items', 'client'])->orderByDesc('created_at')->paginate(20)
        )->response();
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_id' => ['required', 'uuid', Rule::exists('clients', 'id')->where('is_active', true)],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => ['required', 'array:product_id,quantity,unit_price'],
            'items.*.product_id' => ['required', 'uuid'],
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
                'quantity' => (int) $item['quantity'],
                'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
            ];
        }

        $orderId = (string) Str::uuid();
        $eventId = (string) Str::uuid();
        $correlationId = (string) Str::uuid();
        $totalAmount = number_format($totalCents / 100, 2, '.', '');

        $order = DB::transaction(function () use (
            $validated,
            $items,
            $orderId,
            $eventId,
            $correlationId,
            $totalCents,
            $totalAmount
        ) {
            $order = Order::create([
                'id' => $orderId,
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

            $event = new PedidoCriado(
                eventId: $eventId,
                correlationId: $correlationId,
                source: 'ms-orders',
                target: '*',
                occurredAt: now()->toIso8601String(),
                pedidoId: $orderId,
                clienteId: $validated['client_id'],
                valorTotal: $totalCents / 100,
                itens: $items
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
}
