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
                    'rejected', 'compensation_failed' => 'failed',
                    'cancelled' => 'cancelled',
                    default => 'pending',
                },
                'status' => $reservation?->status ?? 'waiting',
                'message' => match ($reservation?->status) {
                    'reserved' => 'Estoque reservado para o pedido.',
                    'rejected', 'compensation_failed' => $reservation->message
                        ?? 'A reserva do estoque falhou.',
                    'cancelled' => 'Reserva de estoque compensada.',
                    null => 'Aguardando processamento do pedido pelo inventário.',
                    default => 'O inventário está processando o pedido.',
                },
                'updated_at' => $reservation?->updated_at?->toISOString(),
            ],
        ]);
    }
}
