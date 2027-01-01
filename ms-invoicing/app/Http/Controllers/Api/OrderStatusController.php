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
                    default => 'pending',
                },
                'status' => $invoice?->status ?? 'waiting',
                'message' => $invoice
                    ? ($invoice->status === 'issued' ? 'Fatura emitida.' : 'Emissão da fatura em andamento.')
                    : 'Aguardando processamento do pedido pelo faturamento.',
                'updated_at' => $invoice?->updated_at?->toISOString(),
            ],
        ]);
    }
}
