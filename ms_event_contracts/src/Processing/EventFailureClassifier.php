<?php

namespace Acme\EventContracts\Processing;

use Acme\EventContracts\Processing\Exceptions\BrokerConnectionException;
use Acme\EventContracts\Processing\Exceptions\BrokerNackException;
use Acme\EventContracts\Processing\Exceptions\NoRouteException;
use Acme\EventContracts\Processing\Exceptions\PermanentEventException;
use InvalidArgumentException;
use JsonException;
use Throwable;

final class EventFailureClassifier
{
    public function classify(Throwable $exception): string
    {
        if ($exception instanceof NoRouteException) {
            return 'no_route';
        }

        if ($exception instanceof BrokerNackException) {
            return 'broker_nack';
        }

        if (
            $exception instanceof BrokerConnectionException
            || is_a($exception, 'PhpAmqpLib\\Exception\\AMQPExceptionInterface')
        ) {
            return 'broker_connection';
        }

        if (
            $exception instanceof PermanentEventException
            || $exception instanceof InvalidArgumentException
            || $exception instanceof JsonException
            || is_a($exception, 'Illuminate\\Validation\\ValidationException')
            || is_a($exception, 'Illuminate\\Database\\Eloquent\\ModelNotFoundException')
        ) {
            return 'permanent_handler';
        }

        return 'transient_handler';
    }

    public function isPermanent(Throwable $exception): bool
    {
        return $this->classify($exception) === 'permanent_handler';
    }
}
