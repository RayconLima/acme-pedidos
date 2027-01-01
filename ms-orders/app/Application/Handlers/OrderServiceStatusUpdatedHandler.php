<?php

namespace App\Application\Handlers;

use Acme\EventContracts\Events\OrderServiceStatusUpdated;
use App\Models\Order;
use App\Models\OrderServiceStatus;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

class OrderServiceStatusUpdatedHandler
{
    private const SERVICES = ['inventory', 'shipping', 'invoicing', 'notification'];

    private const STATES = ['pending', 'completed', 'failed', 'cancelled'];

    private const REQUIRED_SERVICES = ['inventory', 'shipping', 'invoicing'];

    public function handle(array $event): void
    {
        $payload = $event['payload'] ?? null;

        if (
            ($event['event_type'] ?? null) !== OrderServiceStatusUpdated::EVENT_TYPE
            || ! is_string($event['event_id'] ?? null)
            || ! is_string($event['occurred_at'] ?? null)
            || ! is_array($payload)
            || ! is_string($payload['pedido_id'] ?? null)
            || ! in_array($payload['service'] ?? null, self::SERVICES, true)
            || ! in_array($payload['state'] ?? null, self::STATES, true)
            || ! is_string($payload['status'] ?? null)
            || ! is_string($payload['message'] ?? null)
            || ! is_string($payload['origin_event_id'] ?? null)
        ) {
            throw new InvalidArgumentException('Order service status event contains an invalid payload.');
        }

        $occurredAt = CarbonImmutable::parse($event['occurred_at']);
        $order = Order::query()->whereKey($payload['pedido_id'])->lockForUpdate()->firstOrFail();
        $serviceStatus = OrderServiceStatus::query()
            ->where('order_id', $order->id)
            ->where('service', $payload['service'])
            ->lockForUpdate()
            ->first();

        if ($this->isStale($serviceStatus, $payload, $occurredAt)) {
            return;
        }

        OrderServiceStatus::query()->updateOrCreate(
            [
                'order_id' => $order->id,
                'service' => $payload['service'],
            ],
            [
                'event_id' => $event['event_id'],
                'source_event_id' => $payload['origin_event_id'],
                'state' => $payload['state'],
                'status' => $payload['status'],
                'message' => $payload['message'],
                'occurred_at' => $occurredAt,
            ]
        );

        $this->updateOrderStatus($order);
    }

    private function isStale(
        ?OrderServiceStatus $current,
        array $incoming,
        CarbonImmutable $occurredAt
    ): bool {
        if ($current === null) {
            return false;
        }

        if ($current->state === 'cancelled' && $incoming['state'] !== 'cancelled') {
            return true;
        }

        if (
            $incoming['service'] === 'shipping'
            && in_array($current->status, ['shipped', 'delivered'], true)
            && $incoming['status'] === 'awaiting_dispatch'
        ) {
            return true;
        }

        return $current->occurred_at !== null
            && CarbonImmutable::parse($current->occurred_at)->greaterThan($occurredAt);
    }

    private function updateOrderStatus(Order $order): void
    {
        $statuses = OrderServiceStatus::query()
            ->where('order_id', $order->id)
            ->get()
            ->keyBy('service');

        if (in_array($order->status, ['CANCELLED', 'CANCELLATION_FAILED'], true)) {
            return;
        }

        if ($order->status === 'CANCELLING') {
            foreach (self::REQUIRED_SERVICES as $service) {
                if (in_array($statuses->get($service)?->status, ['compensation_failed', 'cancellation_rejected'], true)) {
                    $this->saveStatus($order, 'CANCELLATION_FAILED');

                    return;
                }
            }

            foreach (self::REQUIRED_SERVICES as $service) {
                if ($statuses->get($service)?->state !== 'cancelled') {
                    return;
                }
            }

            $this->saveStatus($order, 'CANCELLED');

            return;
        }

        foreach (self::REQUIRED_SERVICES as $service) {
            if ($statuses->get($service)?->state === 'failed') {
                $this->saveStatus($order, 'FAILED');

                return;
            }
        }

        if (
            $statuses->get('inventory')?->status === 'reserved'
            && $statuses->get('invoicing')?->status === 'issued'
            && in_array($statuses->get('shipping')?->status, ['awaiting_dispatch', 'shipped', 'delivered'], true)
        ) {
            $this->saveStatus($order, 'COMPLETED');

            return;
        }

        $hasRequiredProgress = collect(self::REQUIRED_SERVICES)
            ->contains(fn (string $service): bool => $statuses->has($service));

        $this->saveStatus($order, $hasRequiredProgress ? 'PROCESSING' : 'CREATED');
    }

    private function saveStatus(Order $order, string $status): void
    {
        if ($order->status !== $status) {
            $order->status = $status;
            $order->save();
        }
    }
}
