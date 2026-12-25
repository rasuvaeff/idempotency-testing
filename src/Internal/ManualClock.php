<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * The clock a scenario hands to the storage under test and moves by hand.
 *
 * @internal
 */
final class ManualClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct()
    {
        $this->now = Fixtures::at(0);
    }

    #[\Override]
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    /**
     * Moves the clock to the given number of seconds after the start.
     */
    public function moveTo(int $seconds): void
    {
        $this->now = Fixtures::at($seconds);
    }
}
