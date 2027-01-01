<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\JsonResponse;

class OrderStatusController extends Controller
{
    public function show(string $order): JsonResponse
    {
        $invoice = Invoice::query()->where('order_id', $order)->first();

        return response()->json([
            'data' => [
                'service' => 'invoicing',
                'state' => match ($invoice?->status) {
                    'issued' => 'completed',
                    'failed' => 'failed',
                    'cancelled' => 'cancelled',
                    default => 'pending',
                },
                'status' => $invoice?->status ?? 'waiting',
                'message' => match ($invoice?->status) {
                    'issued' => 'Fatura emitida.',
                    'cancelled' => 'Fatura cancelada.',
                    'failed' => 'A emissão da fatura falhou.',
                    null => 'Aguardando processamento do pedido pelo faturamento.',
                    default => 'Emissão da fatura em andamento.',
                },
                'updated_at' => $invoice?->updated_at?->toISOString(),
            ],
        ]);
    }
}
