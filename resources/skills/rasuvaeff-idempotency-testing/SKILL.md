---
name: rasuvaeff-idempotency-testing
description: >-
  Contract checks for rasuvaeff/idempotency storages with
  rasuvaeff/idempotency-testing — StorageContract::scenarios(),
  expiryScenarios(), takeoverScenarios(), fingerprintScenarios(),
  deadlineScenarios(), StorageScenario::run(). Use when writing or reviewing
  an IdempotencyStorage implementation, when a contract scenario fails, or
  when wiring the scenarios into a Testo or PHPUnit data provider in a project
  that has this package installed.
---

# rasuvaeff/idempotency-testing

Named scenarios that tell whether a storage of `rasuvaeff/idempotency` does
what the middleware relies on. No test framework dependency. Namespace
`Rasuvaeff\IdempotencyTesting\`.

## Safety rules — verify these on every change

1. **Never run the scenarios against real data.** They write and delete
   freely. Use a test database or an in-memory storage.

2. **The factory returns an EMPTY storage.** Truncate the table or create a
   new database inside the factory — rows left by the previous scenario make
   the next one fail with a misleading report.

3. **Pick the groups the storage qualifies for, and no more.** Records that
   expire by the given clock: `expiryScenarios()`. Claims that expire by it:
   `takeoverScenarios()`. A storage that leaves expiry to its backend (a Redis
   key TTL) runs neither; forcing them only produces failures that say
   nothing about the storage.

4. **Build the storage with a claim TTL of `StorageContract::CLAIM_TTL_SECONDS`**
   for the takeover and deadline groups, on the clock the factory receives,
   with any random cleanup turned off.

5. **Do not weaken a storage to make a scenario pass, and do not skip a
   scenario.** A failure names the step, the expected value and the storage's
   answer; fix the storage. Typical causes: `store()` written as an upsert,
   `release()` that deletes whatever claim is under the key, a token derived
   from the deadline alone (two claims in one second share it), a missing
   check that the record belongs to the claim.

## Wiring

```php
use Psr\Clock\ClockInterface;
use Rasuvaeff\IdempotencyTesting\StorageContract;
use Rasuvaeff\IdempotencyTesting\StorageScenario;

// data provider
foreach ([...StorageContract::scenarios(), ...StorageContract::takeoverScenarios()] as $name => $scenario) {
    yield $name => [$scenario];
}

// test body
$scenario->run(fn (ClockInterface $clock) => new MyStorage(
    $this->emptyDatabase(),
    $clock,
    claimTtlSeconds: StorageContract::CLAIM_TTL_SECONDS,
));
```

Testo: `#[DataProvider]` + `#[ExpectNoAssertions]`. PHPUnit: `#[DataProvider]`
+ `#[DoesNotPerformAssertions]`.

## Reading a failure

| Report | What the storage did |
|---|---|
| `store() by a claim that was taken over: expected false, got true` | wrote without checking the claim token |
| `release() by a receipt whose claim is gone: expected false, got true` | deleted a claim that is not the caller's |
| `two claims of one key carry the same token: expected false, got true` | the token is not unique per claim |
| `claim() of the free key "order-1": the key was refused` | an expired record or claim still holds the key after `load()` |
| `load() of a body that is not valid UTF-8, body: …` | the body went through a text column unencoded |
| `The storage does not implement ClaimedDeadlineProvider` | a capability group was run against a storage without it |

## Not covered

Two processes claiming one key at the same instant, the backend's cleanup of
expired rows, and the exact moment of expiry. Test those in the backend.
