<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderReservation;
use Illuminate\Http\JsonResponse;

class OrderStatusController extends Controller
{
    public function show(string $order): JsonResponse
    {
        $reservation = OrderReservation::query()->where('order_id', $order)->first();

        return response()->json([
            'data' => [
                'service' => 'inventory',
                'state' => match ($reservation?->status) {
                    'reserved' => 'completed',
                    'rejected' => 'failed',
                    default => 'pending',
                },
                'status' => $reservation?->status ?? 'waiting',
                'message' => $reservation?->message
                    ?? 'Aguardando processamento do pedido pelo inventário.',
                'updated_at' => $reservation?->updated_at?->toISOString(),
            ],
        ]);
    }
}
