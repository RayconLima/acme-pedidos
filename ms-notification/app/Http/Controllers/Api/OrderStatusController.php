<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderNotification;
use Illuminate\Http\JsonResponse;

class OrderStatusController extends Controller
{
    public function show(string $order): JsonResponse
    {
        $notification = OrderNotification::query()->where('order_id', $order)->first();

        return response()->json([
            'data' => [
                'service' => 'notification',
                'state' => match ($notification?->status) {
                    'failed' => 'failed',
                    'cancelled' => 'cancelled',
                    default => 'pending',
                },
                'status' => $notification
                    ? ($notification->status === 'pending' ? 'queued' : $notification->status)
                    : 'waiting',
                'message' => match ($notification?->status) {
                    'cancelled' => 'Notificação pendente cancelada.',
                    'failed' => 'O processamento da notificação falhou.',
                    null => 'Aguardando processamento do pedido pelo serviço de notificações.',
                    default => 'Notificação registrada; o envio externo ainda não está configurado.',
                },
                'updated_at' => $notification?->updated_at?->toISOString(),
            ],
        ]);
    }
}
