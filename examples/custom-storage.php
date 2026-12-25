<?php

declare(strict_types=1);

/**
 * Runs the contract against the core's InMemoryIdempotencyStorage, then
 * against a storage with a defect, and prints what the scenarios report.
 *
 * Run: php examples/custom-storage.php
 */

require dirname(__DIR__) . '/vendor/autoload.php';

use Psr\Clock\ClockInterface;
use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyFingerprint;
use Rasuvaeff\Idempotency\IdempotencyKey;
use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\Idempotency\InMemoryIdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;
use Rasuvaeff\IdempotencyTesting\StorageContract;

/**
 * A storage that writes the record whoever asks: `store()` is an upsert, the
 * way a storage written before claim receipts would do it.
 */
final class UpsertingStorage implements IdempotencyStorage
{
    /** @var array<string, IdempotencyRecord> */
    private array $records = [];

    /** @var array<string, string> key => token */
    private array $claims = [];

    public function load(IdempotencyKey $key): ?IdempotencyRecord
    {
        return $this->records[$key->value] ?? null;
    }

    public function claim(IdempotencyKey $key, IdempotencyFingerprint $fingerprint): ?IdempotencyClaim
    {
        if (isset($this->claims[$key->value]) || isset($this->records[$key->value])) {
            return null;
        }

        return new IdempotencyClaim($key, $fingerprint, $this->claims[$key->value] = bin2hex(random_bytes(8)));
    }

    public function store(IdempotencyClaim $claim, IdempotencyRecord $record): bool
    {
        // no ownership check: the defect
        $this->records[$record->key->value] = $record;
        unset($this->claims[$record->key->value]);

        return true;
    }

    public function release(IdempotencyClaim $claim): bool
    {
        if (($this->claims[$claim->key->value] ?? null) !== $claim->token) {
            return false;
        }

        unset($this->claims[$claim->key->value]);

        return true;
    }
}

/**
 * @param Closure(ClockInterface): IdempotencyStorage $factory
 */
$run = static function (string $title, Closure $factory): void {
    $failed = 0;
    $scenarios = StorageContract::scenarios();

    echo $title, "\n";

    foreach ($scenarios as $name => $scenario) {
        try {
            $scenario->run($factory);
        } catch (ContractViolationException $violation) {
            ++$failed;
            echo "  FAIL  {$name}\n        {$violation->getMessage()}\n";
        } catch (Throwable $error) {
            ++$failed;
            echo "  FAIL  {$name}\n        ", $error::class, ': ', $error->getMessage(), "\n";
        }
    }

    printf("  %d of %d scenarios pass\n\n", count($scenarios) - $failed, count($scenarios));
};

$run('InMemoryIdempotencyStorage', static fn(ClockInterface $clock): IdempotencyStorage => new InMemoryIdempotencyStorage($clock));
$run('UpsertingStorage', static fn(ClockInterface $clock): IdempotencyStorage => new UpsertingStorage());
