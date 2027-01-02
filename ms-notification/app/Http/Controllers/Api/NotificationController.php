<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OrderNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 20), 1), 50);
        $query = OrderNotification::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        $unreadCount = (clone $query)->whereNull('read_at')->count();
        $notifications = $query->paginate($perPage);

        return response()->json([
            'data' => $notifications->getCollection()
                ->map(fn (OrderNotification $notification): array => $this->toArray($notification))
                ->values(),
            'meta' => [
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                'total' => $notifications->total(),
                'unread_count' => $unreadCount,
            ],
        ]);
    }

    public function markRead(OrderNotification $notification): JsonResponse
    {
        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return response()->json(['data' => $this->toArray($notification)]);
    }

    private function toArray(OrderNotification $notification): array
    {
        $payload = $notification->payload ?? [];
        $type = $payload['type'] ?? 'order_created';
        $items = $payload['items'] ?? [];

        return [
            'id' => $notification->id,
            'order_id' => $notification->order_id,
            'type' => $type,
            'title' => match ($type) {
                'order_cancelled' => 'Pedido cancelado',
                default => 'Novo pedido recebido',
            },
            'message' => match ($type) {
                'order_cancelled' => 'O pedido foi cancelado.',
                default => 'O pedido foi registrado e aguarda processamento.',
            },
            'status' => $notification->status,
            'items_count' => is_array($items) ? count($items) : 0,
            'read_at' => $notification->read_at?->toISOString(),
            'created_at' => $notification->created_at?->toISOString(),
        ];
    }
}
