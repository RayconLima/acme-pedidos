<?php

namespace Acme\EventContracts\Processing;

use InvalidArgumentException;

final class RetryPolicy
{
    /** @var list<int> */
    private array $delays;

    /**
     * @param  list<int>  $delays
     */
    public function __construct(array $delays)
    {
        if ($delays === [] || array_filter($delays, static fn ($delay): bool => ! is_int($delay) || $delay < 1) !== []) {
            throw new InvalidArgumentException('Retry delays must be a non-empty list of positive integers.');
        }

        $this->delays = array_values($delays);
    }

    public function delayForRetry(int $retriesCompleted): ?int
    {
        if ($retriesCompleted < 0) {
            throw new InvalidArgumentException('Retry count cannot be negative.');
        }

        return $this->delays[$retriesCompleted] ?? null;
    }

    public function maxRetries(): int
    {
        return count($this->delays);
    }
}
