<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\StorageContract;

/**
 * A claim that outlived its deadline and was taken over, the way it happens
 * to a request slower than the claim TTL. The storage is built with a claim
 * TTL of {@see StorageContract::CLAIM_TTL_SECONDS} and reads the scenario's
 * clock.
 *
 * @internal
 */
final class TakeoverScenarios
{
    private const int BEFORE = StorageContract::CLAIM_TTL_SECONDS - 1;

    private const int AFTER = StorageContract::CLAIM_TTL_SECONDS + 1;

    public static function claimHoldsUntilItsDeadline(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $claim = Fixtures::claim($storage);

        $clock->moveTo(self::BEFORE);

        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() a second before the claim deadline');
        Check::taken($storage, 'order-1', 'claim() a second before the claim deadline');

        $record = Fixtures::recordOf($claim);
        Check::same($storage->store($claim, $record), expected: true, what: 'store() a second before the claim deadline');
        Check::stored($storage, $record, 'load() after store() before the deadline');
    }

    public static function expiredClaimIsTakenOver(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $late = Fixtures::claim($storage);

        $clock->moveTo(self::AFTER);
        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() after the claim deadline');
        $current = Fixtures::claim($storage);

        Check::same($current->token === $late->token, expected: false, what: 'the takeover carries the token of the claim it replaced');
        Check::taken($storage, 'order-1', 'claim() of a key that was just taken over');
    }

    public static function lateStoreDoesNotWriteOverTheTakeover(IdempotencyStorage $storage, ManualClock $clock): void
    {
        [$late, $current] = self::takeOver($storage, $clock);

        Check::same($storage->store($late, Fixtures::recordOf($late, body: 'late', statusCode: 500)), expected: false, what: 'store() by a claim that was taken over');
        Check::same($storage->load($late->key), expected: null, what: 'load() after store() by a claim that was taken over');
        Check::taken($storage, 'order-1', 'claim() after store() by a claim that was taken over');

        $record = Fixtures::recordOf($current, body: 'current', expiresAt: 2 * Fixtures::RECORD_EXPIRES);
        Check::same($storage->store($current, $record), expected: true, what: 'store() by the claim that took over');
        Check::stored($storage, $record, 'load() after store() by the claim that took over');
    }

    public static function lateReleaseDoesNotFreeTheTakeover(IdempotencyStorage $storage, ManualClock $clock): void
    {
        [$late, $current] = self::takeOver($storage, $clock);

        Check::same($storage->release($late), expected: false, what: 'release() by a claim that was taken over');
        Check::taken($storage, 'order-1', 'claim() after release() by a claim that was taken over');
        Check::same($storage->release($current), expected: true, what: 'release() by the claim that took over');
    }

    public static function lateStoreDoesNotReplaceTheNewRecord(IdempotencyStorage $storage, ManualClock $clock): void
    {
        [$late, $current] = self::takeOver($storage, $clock);
        $record = Fixtures::recordOf($current, body: 'current', expiresAt: 2 * Fixtures::RECORD_EXPIRES);
        $storage->store($current, $record);

        Check::same($storage->store($late, Fixtures::recordOf($late, body: 'late', statusCode: 500)), expected: false, what: 'store() by a claim that was taken over, over the new record');
        Check::stored($storage, $record, 'load() after a late store() over the new record');
    }

    public static function lateStoreLandsWhenNobodyTookTheKey(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $late = Fixtures::claim($storage);

        $clock->moveTo(self::AFTER);
        $record = Fixtures::recordOf($late, body: 'slow but alone', expiresAt: 2 * Fixtures::RECORD_EXPIRES);

        Check::same($storage->store($late, $record), expected: true, what: 'store() after the deadline, with no takeover');
        Check::stored($storage, $record, 'load() after store() past the deadline');
        Check::taken($storage, 'order-1', 'claim() after store() past the deadline');
    }

    public static function takeoverOfOneKeyLeavesTheOthers(IdempotencyStorage $storage, ManualClock $clock): void
    {
        Fixtures::claim($storage, 'order-1');

        $clock->moveTo(self::BEFORE);
        $fresh = Fixtures::claim($storage, 'order-2');

        $clock->moveTo(self::AFTER);
        $storage->load(Fixtures::key('order-1'));
        $storage->load(Fixtures::key('order-2'));

        Check::taken($storage, 'order-2', 'claim() of a key whose claim has not reached its deadline');
        Check::same($storage->release($fresh), expected: true, what: 'release() of a claim that has not reached its deadline');
    }

    /**
     * @return array{IdempotencyClaim, IdempotencyClaim} the claim that ran out of time and the one that took the key over
     */
    private static function takeOver(IdempotencyStorage $storage, ManualClock $clock): array
    {
        $late = Fixtures::claim($storage);

        $clock->moveTo(self::AFTER);
        // the middleware reads before it claims; a storage may notice the dead claim there
        $storage->load(Fixtures::key());

        return [$late, Fixtures::claim($storage)];
    }
}
