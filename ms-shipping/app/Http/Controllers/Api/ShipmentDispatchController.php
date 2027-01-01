<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Infrastructure\Messaging\OrderStatusEventRecorder;
use App\Infrastructure\Messaging\OrderStatusOutboxPublisher;
use App\Models\Shipment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ShipmentDispatchController extends Controller
{
    public function dispatch(
        string $order,
        OrderStatusEventRecorder $statusEvents,
        OrderStatusOutboxPublisher $outboxPublisher
    ): JsonResponse {
        $result = DB::transaction(function () use ($order, $statusEvents): array {
            $shipment = Shipment::query()->where('order_id', $order)->lockForUpdate()->firstOrFail();

            if ($shipment->status === 'cancelled') {
                return [$shipment, 409, 'Pedido cancelado não pode ser despachado.'];
            }

            if (in_array($shipment->status, ['shipped', 'delivered'], true)) {
                return [$shipment, 200, null];
            }

            if ($shipment->status !== 'awaiting_dispatch') {
                return [$shipment, 409, 'Envio não está aguardando despacho.'];
            }

            $shipment->status = 'shipped';
            $shipment->save();

            $statusEvents->record(
                $shipment->order_id,
                $shipment->event_id,
                $shipment->order_id,
                'completed',
                'shipped',
                'Pedido despachado.'
            );

            return [$shipment, 200, null];
        });

        $outboxPublisher->publishPending();

        [$shipment, $statusCode, $error] = $result;
        if ($error !== null) {
            return response()->json(['message' => $error], $statusCode);
        }

        return response()->json([
            'data' => [
                'order_id' => $shipment->order_id,
                'service' => 'shipping',
                'state' => 'completed',
                'status' => $shipment->status,
            ],
        ], $statusCode);
    }
}
