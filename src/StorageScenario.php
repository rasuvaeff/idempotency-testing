<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting;

use Closure;
use Psr\Clock\ClockInterface;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\Internal\ManualClock;

/**
 * One named check of {@see IdempotencyStorage}.
 *
 * @api
 */
final readonly class StorageScenario
{
    /**
     * @param non-empty-string $name
     * @param Closure(IdempotencyStorage, ManualClock): void $steps
     *
     * @internal build scenarios through {@see StorageContract}
     */
    public function __construct(
        public string $name,
        private Closure $steps,
    ) {}

    /**
     * Runs the scenario against a storage the factory builds for it.
     *
     * The storage must be empty. Scenarios that move time — every group but
     * {@see StorageContract::scenarios()} and
     * {@see StorageContract::fingerprintScenarios()} — also need it to read
     * the time from the given clock.
     *
     * @param Closure(ClockInterface): IdempotencyStorage $factory
     *
     * @throws ContractViolationException when the storage breaks the contract
     */
    public function run(Closure $factory): void
    {
        $clock = new ManualClock();

        ($this->steps)($factory($clock), $clock);
    }
}
