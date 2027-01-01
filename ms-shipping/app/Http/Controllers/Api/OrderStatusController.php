<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;

class OrderStatusController extends Controller
{
    public function show(string $order): JsonResponse
    {
        $shipment = Shipment::query()->where('order_id', $order)->first();

        return response()->json([
            'data' => [
                'service' => 'shipping',
                'state' => match ($shipment?->status) {
                    'failed' => 'failed',
                    'cancelled' => 'cancelled',
                    'awaiting_dispatch', 'shipped', 'delivered' => 'completed',
                    default => 'pending',
                },
                'status' => $shipment?->status ?? 'waiting',
                'message' => match ($shipment?->status) {
                    'awaiting_dispatch' => 'Envio registrado e pronto para despacho.',
                    'shipped' => 'Pedido despachado.',
                    'delivered' => 'Pedido entregue.',
                    'cancelled' => 'Envio cancelado antes do despacho.',
                    'failed' => 'O processamento do envio falhou.',
                    default => 'Aguardando o recebimento do pedido pelo serviço de expedição.',
                },
                'updated_at' => $shipment?->updated_at?->toISOString(),
            ],
        ]);
    }
}
