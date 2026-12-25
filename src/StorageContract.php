<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting;

use Closure;
use Rasuvaeff\Idempotency\ClaimedDeadlineProvider;
use Rasuvaeff\Idempotency\ClaimedFingerprintProvider;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\Internal\ClaimScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\ExpiryScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\FenceScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\ManualClock;
use Rasuvaeff\IdempotencyTesting\Internal\ProviderScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\RecordScenarios;
use Rasuvaeff\IdempotencyTesting\Internal\TakeoverScenarios;

/**
 * The contract of `rasuvaeff/idempotency` storages as named scenarios.
 *
 * Feed them to the data provider of any test framework: each scenario takes a
 * factory of an empty storage and throws {@see ContractViolationException}
 * when the storage answers differently from what the contract says.
 *
 * The groups follow what a storage can be asked. {@see self::scenarios()} is
 * for every storage. The others are for a storage that has the trait the
 * group names: records that expire by a clock it is given, claims that expire
 * by that clock, {@see ClaimedFingerprintProvider}, {@see ClaimedDeadlineProvider}.
 *
 * What the scenarios cannot see stays with the backend's own tests: two
 * processes claiming one key at the same instant, and whatever the backend
 * does to clean expired rows up.
 *
 * @api
 */
final class StorageContract
{
    /**
     * The claim TTL a storage must be built with for
     * {@see self::takeoverScenarios()} and {@see self::deadlineScenarios()}.
     */
    public const int CLAIM_TTL_SECONDS = 60;

    /**
     * Checks of {@see IdempotencyStorage} that move no time: every storage
     * must pass them.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function scenarios(): array
    {
        return self::named([
            'an unknown key has no record' => ClaimScenarios::unknownKeyHasNoRecord(...),
            'a claim carries its key and fingerprint' => ClaimScenarios::claimCarriesKeyAndFingerprint(...),
            'a claimed key is not claimed twice' => ClaimScenarios::claimedKeyIsNotClaimedTwice(...),
            'a claim in flight has no record' => ClaimScenarios::claimInFlightHasNoRecord(...),
            'release frees the key' => ClaimScenarios::releaseFreesTheKey(...),
            'a claim is released once' => ClaimScenarios::claimIsReleasedOnce(...),
            'keys do not share claims' => ClaimScenarios::keysDoNotShareClaims(...),
            'keys that differ only in case are different keys' => ClaimScenarios::keysDifferingInCaseAreDifferent(...),
            'every claim has its own token' => ClaimScenarios::everyClaimHasItsOwnToken(...),
            'a stored record is read back unchanged' => RecordScenarios::storedRecordIsReadBackUnchanged(...),
            'a response with no body and no headers is kept' => RecordScenarios::emptyResponseIsKept(...),
            'a binary body is kept byte for byte' => RecordScenarios::binaryBodyIsKeptByteForByte(...),
            'a body larger than 64 KiB is kept whole' => RecordScenarios::largeBodyIsKeptWhole(...),
            'a finished key is not claimed again' => RecordScenarios::finishedKeyIsNotClaimedAgain(...),
            'release after store leaves the record' => RecordScenarios::releaseAfterStoreLeavesTheRecord(...),
            'a claim is finished once' => RecordScenarios::claimIsFinishedOnce(...),
            'a record of another key is refused' => RecordScenarios::recordOfAnotherKeyIsRefused(...),
            'a record of another payload is refused' => RecordScenarios::recordOfAnotherPayloadIsRefused(...),
            'store after release writes into the free key' => FenceScenarios::storeAfterReleaseWritesIntoTheFreeKey(...),
            'an old receipt cannot release the new claim' => FenceScenarios::oldReceiptCannotReleaseTheNewClaim(...),
            'an old receipt cannot write over the new claim' => FenceScenarios::oldReceiptCannotWriteOverTheNewClaim(...),
            'an old receipt cannot write over the new record' => FenceScenarios::oldReceiptCannotWriteOverTheNewRecord(...),
        ]);
    }

    /**
     * For a storage whose records expire by the clock the factory receives.
     * A storage that leaves expiry to its backend (a Redis key TTL) cannot be
     * asked: the scenario's clock does not reach it.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function expiryScenarios(): array
    {
        return self::named([
            'a record is served until it expires' => ExpiryScenarios::recordIsServedUntilItExpires(...),
            'an expired record is gone' => ExpiryScenarios::expiredRecordIsGone(...),
            'a key whose record expired is claimed again' => ExpiryScenarios::expiredKeyIsClaimedAgain(...),
            'the expiry of one key leaves the others' => ExpiryScenarios::expiryOfOneKeyLeavesTheOthers(...),
        ]);
    }

    /**
     * For a storage whose claims expire by the clock the factory receives.
     * Build it with a claim TTL of {@see self::CLAIM_TTL_SECONDS}.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function takeoverScenarios(): array
    {
        return self::named([
            'a claim holds the key until its deadline' => TakeoverScenarios::claimHoldsUntilItsDeadline(...),
            'a claim past its deadline is taken over' => TakeoverScenarios::expiredClaimIsTakenOver(...),
            'a late store does not write over the takeover' => TakeoverScenarios::lateStoreDoesNotWriteOverTheTakeover(...),
            'a late release does not free the takeover' => TakeoverScenarios::lateReleaseDoesNotFreeTheTakeover(...),
            'a late store does not replace the new record' => TakeoverScenarios::lateStoreDoesNotReplaceTheNewRecord(...),
            'a late store lands when nobody took the key' => TakeoverScenarios::lateStoreLandsWhenNobodyTookTheKey(...),
            'the takeover of one key leaves the others' => TakeoverScenarios::takeoverOfOneKeyLeavesTheOthers(...),
        ]);
    }

    /**
     * For a storage that implements {@see ClaimedFingerprintProvider}.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function fingerprintScenarios(): array
    {
        return self::named([
            'claimedFingerprint reports the claim in flight' => ProviderScenarios::fingerprintOfAClaimInFlight(...),
            'claimedFingerprint is gone with the claim' => ProviderScenarios::fingerprintIsGoneWithTheClaim(...),
        ]);
    }

    /**
     * For a storage that implements {@see ClaimedDeadlineProvider}. Build it
     * with a claim TTL of {@see self::CLAIM_TTL_SECONDS}; it must read the
     * clock the factory receives.
     *
     * @return array<non-empty-string, StorageScenario> keyed by scenario name
     */
    public static function deadlineScenarios(): array
    {
        return self::named([
            'claimedDeadline reports the claim in flight' => ProviderScenarios::deadlineOfAClaimInFlight(...),
            'claimedDeadline is gone with the claim' => ProviderScenarios::deadlineIsGoneWithTheClaim(...),
        ]);
    }

    /**
     * @param array<non-empty-string, Closure(IdempotencyStorage, ManualClock): void> $steps
     *
     * @return array<non-empty-string, StorageScenario>
     */
    private static function named(array $steps): array
    {
        $scenarios = [];

        foreach ($steps as $name => $step) {
            $scenarios[$name] = new StorageScenario($name, $step);
        }

        return $scenarios;
    }
}
