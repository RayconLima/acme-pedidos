<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderTrackingController extends Controller
{
    private const VALID_STATES = ['pending', 'completed', 'failed'];

    public function show(string $order): JsonResponse
    {
        $orderModel = Order::with(['items', 'client'])->findOrFail($order);
        $statuses = [];

        foreach (config('services.order_tracking.services', []) as $service => $baseUrl) {
            $statuses[$service] = $this->fetchServiceStatus($service, $baseUrl, $orderModel->id);
        }

        $overallStatus = $this->overallStatus($statuses);
        if ($orderModel->status !== $overallStatus) {
            $orderModel->status = $overallStatus;
            $orderModel->save();
        }

        return response()->json([
            'data' => [
                'order' => OrderResource::make($orderModel)->resolve(request()),
                'services' => $statuses,
                'overall_status' => $overallStatus,
                'checked_at' => now()->toIso8601String(),
            ],
        ]);
    }

    private function overallStatus(array $statuses): string
    {
        $states = array_column($statuses, 'state');

        if (in_array('failed', $states, true)) {
            return 'FAILED';
        }

        if ($states === [] || in_array('unavailable', $states, true)) {
            return 'UNAVAILABLE';
        }

        if (count(array_filter($states, static fn (string $state): bool => $state !== 'completed')) === 0) {
            return 'COMPLETED';
        }

        if (in_array('completed', $states, true)) {
            return 'PROCESSING';
        }

        return 'CREATED';
    }

    private function fetchServiceStatus(string $service, string $baseUrl, string $orderId): array
    {
        $url = rtrim($baseUrl, '/').'/api/orders/'.rawurlencode($orderId).'/status';

        try {
            $response = Http::acceptJson()
                ->connectTimeout(1)
                ->timeout((int) config('services.order_tracking.timeout', 2))
                ->get($url);
        } catch (ConnectionException $exception) {
            Log::warning('Order tracking service is unavailable.', [
                'service' => $service,
                'order_id' => $orderId,
                'error' => $exception->getMessage(),
            ]);

            return $this->unavailableStatus($service);
        }

        if (!$response->successful()) {
            Log::warning('Order tracking service returned an unsuccessful response.', [
                'service' => $service,
                'order_id' => $orderId,
                'http_status' => $response->status(),
            ]);

            return $this->unavailableStatus($service);
        }

        $data = $response->json('data');

        if (
            !is_array($data)
            || ($data['service'] ?? null) !== $service
            || !in_array($data['state'] ?? null, self::VALID_STATES, true)
            || !is_string($data['status'] ?? null)
            || !is_string($data['message'] ?? null)
            || !(is_string($data['updated_at'] ?? null) || ($data['updated_at'] ?? null) === null)
        ) {
            Log::warning('Order tracking service returned an invalid response.', [
                'service' => $service,
                'order_id' => $orderId,
            ]);

            return $this->unavailableStatus($service);
        }

        return [
            'service' => $service,
            'state' => $data['state'],
            'status' => $data['status'],
            'message' => $data['message'],
            'updated_at' => $data['updated_at'],
        ];
    }

    private function unavailableStatus(string $service): array
    {
        return [
            'service' => $service,
            'state' => 'unavailable',
            'status' => 'unavailable',
            'message' => 'Não foi possível consultar este serviço agora.',
            'updated_at' => null,
        ];
    }
}
