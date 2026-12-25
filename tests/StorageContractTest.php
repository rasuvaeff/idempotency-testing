<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Tests;

use Psr\Clock\ClockInterface;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\Idempotency\InMemoryIdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;
use Rasuvaeff\IdempotencyTesting\Internal\Check;
use Rasuvaeff\IdempotencyTesting\Internal\ClaimScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\ExpiryScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\FenceScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\Fixtures;
use Rasuvaeff\IdempotencyTesting\Internal\ManualClock;
use Rasuvaeff\IdempotencyTesting\Internal\ProviderScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\RecordScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\TakeoverScenarios;
use Rasuvaeff\IdempotencyTesting\StorageContract;
use Rasuvaeff\IdempotencyTesting\StorageScenario;
use Rasuvaeff\IdempotencyTesting\Tests\Support\Defect;
use Rasuvaeff\IdempotencyTesting\Tests\Support\DefectiveStorage;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(StorageContract::class)]
#[Covers(StorageScenario::class)]
#[Covers(ContractViolationException::class)]
#[Covers(Check::class)]
#[Covers(Fixtures::class)]
#[Covers(ManualClock::class)]
#[Covers(ClaimScenarios::class)]
#[Covers(RecordScenarios::class)]
#[Covers(FenceScenarios::class)]
#[Covers(ExpiryScenarios::class)]
#[Covers(TakeoverScenarios::class)]
#[Covers(ProviderScenarios::class)]
final class StorageContractTest
{
    /**
     * The core's storage has no claim deadline, so it is asked everything
     * but the takeover and the deadline.
     */
    #[ExpectNoAssertions]
    #[DataProvider('inMemoryProvider')]
    public function theCoreInMemoryStorageMeetsTheContract(StorageScenario $scenario): void
    {
        $scenario->run(static fn(ClockInterface $clock): IdempotencyStorage => new InMemoryIdempotencyStorage($clock));
    }

    #[ExpectNoAssertions]
    #[DataProvider('scenarioProvider')]
    public function aStorageWithEveryTraitMeetsTheContract(StorageScenario $scenario): void
    {
        $scenario->run(self::factory(null));
    }

    /**
     * The whole matrix, pinned: which scenarios every defect trips and what
     * each of them reports. A scenario that stops noticing a defect, or
     * starts tripping on another check, shows up here.
     *
     * Regenerate with `UPDATE_DEFECT_REPORTS=1 composer test` and read the diff.
     */
    public function theReportsOfEveryDefectArePinned(): void
    {
        $reports = self::reports();
        $file = __DIR__ . '/fixtures/defect-reports.json';
        $json = json_encode($reports, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";

        if (getenv('UPDATE_DEFECT_REPORTS') === '1') {
            file_put_contents($file, $json);
        }

        Assert::same($json, (string) file_get_contents($file));
    }

    public function everyDefectIsCaughtAndEveryScenarioCanFail(): void
    {
        $toothless = array_fill_keys(array_keys(self::all()), value: true);
        $uncaught = [];

        foreach (self::reports() as $defect => $reports) {
            if ($reports === []) {
                $uncaught[] = $defect;
            }

            foreach (array_keys($reports) as $scenario) {
                unset($toothless[$scenario]);
            }
        }

        Assert::same($uncaught, []);
        Assert::same(array_keys($toothless), []);
    }

    public function scenariosAreKeyedByTheirNames(): void
    {
        foreach (self::all() as $name => $scenario) {
            Assert::same($scenario->name, $name);
        }

        Assert::same(\count(StorageContract::scenarios()), 21);
        Assert::same(\count(StorageContract::expiryScenarios()), 4);
        Assert::same(\count(StorageContract::takeoverScenarios()), 7);
        Assert::same(\count(StorageContract::fingerprintScenarios()), 2);
        Assert::same(\count(StorageContract::deadlineScenarios()), 2);
        Assert::same(\count(self::all()), 36);
        Assert::same(StorageContract::CLAIM_TTL_SECONDS, 60);
    }

    public function theStorageReadsTheClockOfTheScenario(): void
    {
        $seen = [];
        $scenario = StorageContract::takeoverScenarios()['a claim past its deadline is taken over'];

        $scenario->run(static function (ClockInterface $clock) use (&$seen): IdempotencyStorage {
            $seen[] = $clock->now()->format('c');

            return new DefectiveStorage($clock, StorageContract::CLAIM_TTL_SECONDS);
        });

        Assert::same($seen, ['2026-01-01T00:00:00+00:00']);
    }

    public function aStorageWithoutACapabilityIsToldSo(): void
    {
        $plain = static fn(ClockInterface $clock): IdempotencyStorage => new class implements IdempotencyStorage {
            #[\Override]
            public function load(\Rasuvaeff\Idempotency\IdempotencyKey $key): ?\Rasuvaeff\Idempotency\IdempotencyRecord
            {
                return null;
            }

            #[\Override]
            public function claim(\Rasuvaeff\Idempotency\IdempotencyKey $key, \Rasuvaeff\Idempotency\IdempotencyFingerprint $fingerprint): ?\Rasuvaeff\Idempotency\IdempotencyClaim
            {
                return null;
            }

            #[\Override]
            public function store(\Rasuvaeff\Idempotency\IdempotencyClaim $claim, \Rasuvaeff\Idempotency\IdempotencyRecord $record): bool
            {
                return false;
            }

            #[\Override]
            public function release(\Rasuvaeff\Idempotency\IdempotencyClaim $claim): bool
            {
                return false;
            }
        };
        $reports = [];

        foreach ([...StorageContract::fingerprintScenarios(), ...StorageContract::deadlineScenarios()] as $scenario) {
            try {
                $scenario->run($plain);
            } catch (ContractViolationException $e) {
                $reports[] = $e->getMessage();
            }
        }

        Assert::same($reports, [
            'The storage does not implement ClaimedFingerprintProvider',
            'The storage does not implement ClaimedFingerprintProvider',
            'The storage does not implement ClaimedDeadlineProvider',
            'The storage does not implement ClaimedDeadlineProvider',
        ]);
    }

    /**
     * @return iterable<string, array{StorageScenario}>
     */
    public static function inMemoryProvider(): iterable
    {
        foreach ([...StorageContract::scenarios(), ...StorageContract::expiryScenarios(), ...StorageContract::fingerprintScenarios()] as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    /**
     * @return iterable<string, array{StorageScenario}>
     */
    public static function scenarioProvider(): iterable
    {
        foreach (self::all() as $name => $scenario) {
            yield $name => [$scenario];
        }
    }

    /**
     * @return array<string, array<string, string>> defect => scenario => report
     */
    private static function reports(): array
    {
        $reports = [];

        foreach (Defect::cases() as $defect) {
            $reports[$defect->name] = [];

            foreach (self::all() as $name => $scenario) {
                try {
                    $scenario->run(self::factory($defect));
                } catch (ContractViolationException $e) {
                    $reports[$defect->name][$name] = $e->getMessage();
                } catch (\Throwable $e) {
                    $reports[$defect->name][$name] = sprintf('%s: %s', $e::class, $e->getMessage());
                }
            }
        }

        return $reports;
    }

    /**
     * @return \Closure(ClockInterface): IdempotencyStorage
     */
    private static function factory(?Defect $defect): \Closure
    {
        return static fn(ClockInterface $clock): IdempotencyStorage => new DefectiveStorage($clock, StorageContract::CLAIM_TTL_SECONDS, $defect);
    }

    /**
     * @return array<non-empty-string, StorageScenario>
     */
    private static function all(): array
    {
        return [
            ...StorageContract::scenarios(),
            ...StorageContract::expiryScenarios(),
            ...StorageContract::takeoverScenarios(),
            ...StorageContract::fingerprintScenarios(),
            ...StorageContract::deadlineScenarios(),
        ];
    }
}
