# rasuvaeff/idempotency-testing

[![Stable Version](https://poser.pugx.org/rasuvaeff/idempotency-testing/v/stable)](https://packagist.org/packages/rasuvaeff/idempotency-testing)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/idempotency-testing/downloads)](https://packagist.org/packages/rasuvaeff/idempotency-testing)
[![Build](https://github.com/rasuvaeff/idempotency-testing/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/idempotency-testing/actions)
[![Static analysis](https://github.com/rasuvaeff/idempotency-testing/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/idempotency-testing/actions)
[![Psalm Level](https://shepherd.dev/github/rasuvaeff/idempotency-testing/level.svg)](https://shepherd.dev/github/rasuvaeff/idempotency-testing)
[![License](https://poser.pugx.org/rasuvaeff/idempotency-testing/license)](https://packagist.org/packages/rasuvaeff/idempotency-testing)

[Русская версия](README.ru.md)

Contract checks for storages of [`rasuvaeff/idempotency`](https://github.com/rasuvaeff/idempotency):
37 named scenarios that tell whether your `IdempotencyStorage` does what the
middleware relies on. No test framework is required.

> Using an AI coding assistant? [llms.txt](llms.txt) has a compact API reference you can use.

## Requirements

- PHP 8.3+
- `rasuvaeff/idempotency` ^0.1
- `psr/clock` ^1.0

## Installation

```bash
composer require --dev rasuvaeff/idempotency-testing
```

## Usage

A scenario takes a factory of an **empty** storage and throws
`ContractViolationException` when the storage answers differently from what the
contract says. Feed the scenarios to a data provider and take the groups your
storage qualifies for.

Testo:

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\IdempotencyTesting\StorageContract;
use Rasuvaeff\IdempotencyTesting\StorageScenario;
use Testo\Assert\ExpectNoAssertions;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
final class MyStorageContractTest
{
    #[ExpectNoAssertions]
    #[DataProvider('scenarios')]
    public function meetsTheContract(StorageScenario $scenario): void
    {
        $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage(
            $this->emptyDatabase(),
            $clock,
            claimTtlSeconds: StorageContract::CLAIM_TTL_SECONDS,
        ));
    }

    public static function scenarios(): iterable
    {
        $scenarios = [
            ...StorageContract::scenarios(),
            ...StorageContract::expiryScenarios(),
            ...StorageContract::takeoverScenarios(),
            ...StorageContract::fingerprintScenarios(),
            ...StorageContract::deadlineScenarios(),
        ];

        foreach ($scenarios as $name => $scenario) {
            yield $name => [$scenario];
        }
    }
}
```

PHPUnit:

```php
#[DataProvider('scenarios')]
#[DoesNotPerformAssertions]
public function testMeetsTheContract(StorageScenario $scenario): void
{
    $scenario->run(fn (ClockInterface $clock): MyStorage => new MyStorage($this->emptyDatabase(), $clock, claimTtlSeconds: 60));
}
```

A violation names the step, what was expected and what the storage answered:

```text
store() by a claim that was taken over: expected false, got true
```

### Which groups to run

| Group | Scenarios | Run it when the storage |
|---|---|---|
| `StorageContract::scenarios()` | 22 | always: nothing here moves time |
| `StorageContract::expiryScenarios()` | 4 | expires records by the clock it is given |
| `StorageContract::takeoverScenarios()` | 7 | expires claims by the clock it is given |
| `StorageContract::fingerprintScenarios()` | 2 | implements `ClaimedFingerprintProvider` |
| `StorageContract::deadlineScenarios()` | 2 | implements `ClaimedDeadlineProvider` and reads the given clock |

A storage that leaves expiry to its backend, such as a Redis key TTL, cannot
run the two expiry groups: the scenario's clock does not reach the backend.
Cover expiry there with the backend's own tests.

### What the factory must do

| Requirement | Why |
|---|---|
| Return a storage that holds nothing | every scenario starts from an empty storage; truncate the table or create a new database in the factory |
| Read the time from the given clock | the expiry, takeover and deadline groups move that clock by hand |
| Use a claim TTL of `StorageContract::CLAIM_TTL_SECONDS` (60) | the takeover and deadline groups place their moments around it |
| Turn random cleanup off | a sweep that fires by chance makes a run differ from the next one |

### API

| Member | Purpose |
|---|---|
| `StorageContract::scenarios()` and the four group methods | `array<name, StorageScenario>` |
| `StorageContract::CLAIM_TTL_SECONDS` | the claim TTL the takeover and deadline groups expect |
| `StorageScenario::$name` | the scenario name, same as the array key |
| `StorageScenario::run(Closure $factory)` | `Closure(ClockInterface): IdempotencyStorage` |
| `ContractViolationException` | what a failed check throws |

### What is checked

| Group | Scenarios |
|---|---|
| Claiming | an unknown key has no record; a claim carries its key and fingerprint; a claimed key is not claimed twice; a claim in flight has no record; `release()` frees the key and works once; keys do not share claims; keys that differ only in case are different keys; every claim has its own token |
| Records | read back unchanged, including repeated headers; an empty response; a binary body; a body over 64 KiB; a finished key is not claimed again; `release()` after `store()` leaves the record; a claim is finished once; a record of another key or payload is refused |
| Old receipt | `store()` after `release()` writes into a free key; a receipt whose claim was released and taken again can neither release nor overwrite the new claim or its record |
| Expiry | a record is served until it expires, then it is gone and the key can be claimed again; other keys are untouched |
| Takeover | a claim holds until its deadline; past it the key is taken over; the late `store()` and `release()` change nothing; a late `store()` lands when nobody took the key; other keys are untouched |
| Capabilities | `claimedFingerprint()` and `claimedDeadline()` answer for a claim in flight only |

### What is not checked

- Two processes claiming one key at the same instant.
- How and when the backend removes expired rows.
- The exact moment of expiry: the scenarios look a second before and a second
  after, so a storage may round inside that second.

These stay with the backend's own integration tests.

## Security

The scenarios write and delete freely. Run them against a test database or an
in-memory storage, never against a table that holds real keys.

## Examples

Runnable scripts live in [`examples/`](examples/).

## Development

```bash
make build        # full gate: validate + normalize + require-checker + cs + psalm + test
make cs-fix
make psalm
make test
make mutation
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
