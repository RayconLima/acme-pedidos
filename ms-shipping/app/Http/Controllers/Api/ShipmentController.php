<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShipmentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'busca' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['awaiting_dispatch', 'shipped', 'delivered', 'cancelled', 'failed'])],
        ]);
        $search = trim($validated['busca'] ?? '');
        $query = Shipment::query()
            ->when($validated['status'] ?? null, fn ($shipments, $status) => $shipments->where('status', $status))
            ->when($search !== '', function ($shipments) use ($search): void {
                $shipments->where(function ($query) use ($search): void {
                    $pattern = '%' . mb_strtolower($search) . '%';
                    $query->whereRaw('LOWER(reference) LIKE ?', [$pattern])
                        ->orWhereRaw('LOWER(order_id) LIKE ?', [$pattern]);
                });
            })
            ->orderByRaw("CASE WHEN status = 'awaiting_dispatch' THEN 0 WHEN status = 'shipped' THEN 1 ELSE 2 END")
            ->orderByDesc('created_at');

        $shipments = $query->paginate(20)->appends($request->query());

        return response()->json([
            'data' => $shipments->getCollection()->map(static fn (Shipment $shipment): array => [
                'id' => $shipment->id,
                'order_id' => $shipment->order_id,
                'reference' => $shipment->reference,
                'status' => $shipment->status,
                'created_at' => $shipment->created_at?->toISOString(),
                'updated_at' => $shipment->updated_at?->toISOString(),
            ])->values(),
            'meta' => [
                'current_page' => $shipments->currentPage(),
                'last_page' => $shipments->lastPage(),
                'total' => $shipments->total(),
            ],
        ]);
    }
}
