<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\IdempotencyStorage;

/**
 * A record that lives until its `expiresAt` by the clock of the scenario.
 *
 * @internal
 */
final class ExpiryScenarios
{
    private const int TTL = 600;

    public static function recordIsServedUntilItExpires(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim, expiresAt: self::TTL);
        $storage->store($claim, $record);

        $clock->moveTo(self::TTL - 1);

        Check::stored($storage, $record, 'load() a second before the record expires');
        Check::taken($storage, 'order-1', 'claim() a second before the record expires');
    }

    public static function expiredRecordIsGone(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $claim = Fixtures::claim($storage);
        $storage->store($claim, Fixtures::recordOf($claim, expiresAt: self::TTL));

        $clock->moveTo(self::TTL + 1);

        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() of an expired record');
    }

    public static function expiredKeyIsClaimedAgain(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $claim = Fixtures::claim($storage);
        $storage->store($claim, Fixtures::recordOf($claim, body: 'first', expiresAt: self::TTL));

        $clock->moveTo(self::TTL + 1);
        // the middleware reads before it claims; the read is where an expired record is noticed
        $storage->load(Fixtures::key());
        $again = Fixtures::claim($storage, 'order-1', 'another payload');

        $record = Fixtures::recordOf($again, body: 'second', expiresAt: 2 * self::TTL);
        Check::same($storage->store($again, $record), expected: true, what: 'store() under a key whose record expired');
        Check::stored($storage, $record, 'load() of the record that replaced an expired one');
    }

    public static function expiryOfOneKeyLeavesTheOthers(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $short = Fixtures::claim($storage, 'order-1');
        $long = Fixtures::claim($storage, 'order-2');
        $storage->store($short, Fixtures::recordOf($short, expiresAt: self::TTL));
        $kept = Fixtures::recordOf($long, expiresAt: 3 * self::TTL);
        $storage->store($long, $kept);

        $clock->moveTo(self::TTL + 1);
        $storage->load(Fixtures::key('order-1'));

        Check::stored($storage, $kept, 'load() of a live record after another one expired');
    }
}
