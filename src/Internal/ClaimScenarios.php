<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyStorage;

/**
 * Taking a key and giving it back.
 *
 * @internal
 */
final class ClaimScenarios
{
    public static function unknownKeyHasNoRecord(IdempotencyStorage $storage): void
    {
        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() of an unknown key');
    }

    public static function claimCarriesKeyAndFingerprint(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);

        Check::same($claim->key->value, 'order-1', 'claim() of a free key, key');
        Check::fingerprint($claim->fingerprint, Fixtures::fingerprint(), 'claim() of a free key, fingerprint');
    }

    public static function claimedKeyIsNotClaimedTwice(IdempotencyStorage $storage): void
    {
        Fixtures::claim($storage);

        Check::same($storage->claim(Fixtures::key(), Fixtures::fingerprint()), expected: null, what: 'claim() of a key in flight');
        Check::same($storage->claim(Fixtures::key(), Fixtures::fingerprint('another payload')), expected: null, what: 'claim() of a key in flight with another payload');
    }

    public static function claimInFlightHasNoRecord(IdempotencyStorage $storage): void
    {
        Fixtures::claim($storage);

        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() of a key in flight');
        Check::taken($storage, 'order-1', 'claim() after load() of a key in flight');
    }

    public static function releaseFreesTheKey(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);

        Check::same($storage->release($claim), expected: true, what: 'release() of a claim in flight');
        Check::same($storage->load(Fixtures::key()), expected: null, what: 'load() after release()');
        Check::same($storage->claim(Fixtures::key(), Fixtures::fingerprint()) instanceof IdempotencyClaim, expected: true, what: 'claim() after release() hands out a claim');
    }

    public static function claimIsReleasedOnce(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $storage->release($claim);

        Check::same($storage->release($claim), expected: false, what: 'a second release() of the same claim');
    }

    public static function keysDoNotShareClaims(IdempotencyStorage $storage): void
    {
        $first = Fixtures::claim($storage, 'order-1');
        $second = Fixtures::claim($storage, 'order-2', 'another payload');

        Check::same($storage->release($first), expected: true, what: 'release() of the first key');
        Check::taken($storage, 'order-2', 'claim() of the second key after release() of the first', 'another payload');

        $record = Fixtures::recordOf($second, body: 'second');
        Check::same($storage->store($second, $record), expected: true, what: 'store() of the second key');
        Check::stored($storage, $record, 'load() of the second key');
        Check::same($storage->load(Fixtures::key('order-1')), expected: null, what: 'load() of the first key after store() of the second');
    }

    public static function keysDifferingInCaseAreDifferent(IdempotencyStorage $storage): void
    {
        $upper = Fixtures::claim($storage, 'Order-1');
        $storage->store($upper, Fixtures::recordOf($upper, body: 'upper'));

        $lower = Fixtures::claim($storage, 'order-1');
        $storage->store($lower, Fixtures::recordOf($lower, body: 'lower'));

        Check::same(
            [$storage->load(Fixtures::key('Order-1'))?->response->body, $storage->load(Fixtures::key('order-1'))?->response->body],
            ['upper', 'lower'],
            'the bodies on record under "Order-1" and "order-1"',
        );
    }

    public static function everyClaimHasItsOwnToken(IdempotencyStorage $storage): void
    {
        $first = Fixtures::claim($storage);
        $storage->release($first);
        $second = Fixtures::claim($storage);

        Check::same($first->token === $second->token, expected: false, what: 'two claims of one key carry the same token');
    }
}
