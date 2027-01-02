<?php

namespace Tests\Unit;

use Acme\EventContracts\Processing\EventFailureClassifier;
use Acme\EventContracts\Processing\Exceptions\BrokerConnectionException;
use Acme\EventContracts\Processing\Exceptions\BrokerNackException;
use Acme\EventContracts\Processing\Exceptions\NoRouteException;
use Acme\EventContracts\Processing\RetryPolicy;
use InvalidArgumentException;
use JsonException;
use PhpAmqpLib\Exception\AMQPIOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EventFailurePolicyTest extends TestCase
{
    public function test_retry_delays_increase_and_stop_at_the_configured_limit(): void
    {
        $policy = new RetryPolicy([1000, 5000, 15000]);

        $this->assertSame(1000, $policy->delayForRetry(0));
        $this->assertSame(5000, $policy->delayForRetry(1));
        $this->assertSame(15000, $policy->delayForRetry(2));
        $this->assertNull($policy->delayForRetry(3));
        $this->assertSame(3, $policy->maxRetries());
    }

    public function test_failure_classifier_distinguishes_broker_and_permanent_handler_errors(): void
    {
        $classifier = new EventFailureClassifier;

        $this->assertSame('no_route', $classifier->classify(new NoRouteException));
        $this->assertSame('broker_nack', $classifier->classify(new BrokerNackException));
        $this->assertSame('broker_connection', $classifier->classify(new BrokerConnectionException));
        $this->assertSame('broker_connection', $classifier->classify(new AMQPIOException));
        $this->assertSame('permanent_handler', $classifier->classify(new InvalidArgumentException));
        $this->assertSame('permanent_handler', $classifier->classify(new JsonException));
        $this->assertSame('transient_handler', $classifier->classify(new RuntimeException));
    }
}
