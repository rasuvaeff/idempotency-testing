<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\ClaimedDeadlineProvider;
use Rasuvaeff\Idempotency\ClaimedFingerprintProvider;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;
use Rasuvaeff\IdempotencyTesting\StorageContract;

/**
 * The optional capabilities: what a storage tells about a claim in flight.
 *
 * @internal
 */
final class ProviderScenarios
{
    public static function fingerprintOfAClaimInFlight(IdempotencyStorage $storage): void
    {
        $provider = self::fingerprints($storage);

        Check::same($provider->claimedFingerprint(Fixtures::key()), expected: null, what: 'claimedFingerprint() of an unknown key');

        Fixtures::claim($storage, 'order-1', 'first payload');
        Fixtures::claim($storage, 'order-2', 'second payload');

        Check::fingerprint($provider->claimedFingerprint(Fixtures::key('order-1')), Fixtures::fingerprint('first payload'), 'claimedFingerprint() of a key in flight');
        Check::fingerprint($provider->claimedFingerprint(Fixtures::key('order-2')), Fixtures::fingerprint('second payload'), 'claimedFingerprint() of another key in flight');
    }

    public static function fingerprintIsGoneWithTheClaim(IdempotencyStorage $storage): void
    {
        $provider = self::fingerprints($storage);

        $released = Fixtures::claim($storage, 'order-1');
        $storage->release($released);
        Check::same($provider->claimedFingerprint(Fixtures::key('order-1')), expected: null, what: 'claimedFingerprint() after release()');

        $finished = Fixtures::claim($storage, 'order-2');
        $storage->store($finished, Fixtures::recordOf($finished));
        Check::same($provider->claimedFingerprint(Fixtures::key('order-2')), expected: null, what: 'claimedFingerprint() of a key that holds a record');
    }

    public static function deadlineOfAClaimInFlight(IdempotencyStorage $storage, ManualClock $clock): void
    {
        $provider = self::deadlines($storage);

        Check::same($provider->claimedDeadline(Fixtures::key()), expected: null, what: 'claimedDeadline() of an unknown key');

        $clock->moveTo(30);
        Fixtures::claim($storage, 'order-1');
        $clock->moveTo(45);
        Fixtures::claim($storage, 'order-2');

        Check::moment($provider->claimedDeadline(Fixtures::key('order-1')), Fixtures::at(30 + StorageContract::CLAIM_TTL_SECONDS), 'claimedDeadline() of a key in flight');
        Check::moment($provider->claimedDeadline(Fixtures::key('order-2')), Fixtures::at(45 + StorageContract::CLAIM_TTL_SECONDS), 'claimedDeadline() of a key claimed later');
    }

    public static function deadlineIsGoneWithTheClaim(IdempotencyStorage $storage): void
    {
        $provider = self::deadlines($storage);

        $released = Fixtures::claim($storage, 'order-1');
        $storage->release($released);
        Check::same($provider->claimedDeadline(Fixtures::key('order-1')), expected: null, what: 'claimedDeadline() after release()');

        $finished = Fixtures::claim($storage, 'order-2');
        $storage->store($finished, Fixtures::recordOf($finished));
        Check::same($provider->claimedDeadline(Fixtures::key('order-2')), expected: null, what: 'claimedDeadline() of a key that holds a record');
    }

    private static function fingerprints(IdempotencyStorage $storage): ClaimedFingerprintProvider
    {
        if (!$storage instanceof ClaimedFingerprintProvider) {
            throw new ContractViolationException('The storage does not implement ClaimedFingerprintProvider');
        }

        return $storage;
    }

    private static function deadlines(IdempotencyStorage $storage): ClaimedDeadlineProvider
    {
        if (!$storage instanceof ClaimedDeadlineProvider) {
            throw new ContractViolationException('The storage does not implement ClaimedDeadlineProvider');
        }

        return $storage;
    }
}
