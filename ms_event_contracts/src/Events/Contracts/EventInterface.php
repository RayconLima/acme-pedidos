<?php

namespace Acme\EventContracts\Events\Contracts;

interface EventInterface
{
    public function eventId(): string;

    public function eventType(): string;

    public function correlationId(): string;

    public function source(): string;

    public function target(): string;

    public function occurredAt(): string;

    public function payload(): array;

    public function toArray(): array;
}
