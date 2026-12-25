<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyStorage;

/**
 * A receipt that no longer owns its key: the claim was released and the key
 * taken again. No time passes here, so every storage can be asked.
 *
 * @internal
 */
final class FenceScenarios
{
    public static function storeAfterReleaseWritesIntoTheFreeKey(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $storage->release($claim);
        $record = Fixtures::recordOf($claim);

        Check::same($storage->store($claim, $record), expected: true, what: 'store() of a released claim into a free key');
        Check::stored($storage, $record, 'load() after store() into a free key');
        Check::taken($storage, 'order-1', 'claim() after store() into a free key');
    }

    public static function oldReceiptCannotReleaseTheNewClaim(IdempotencyStorage $storage): void
    {
        [$old, $current] = self::takeAgain($storage);

        Check::same($storage->release($old), expected: false, what: 'release() by a receipt whose claim is gone');
        Check::taken($storage, 'order-1', 'claim() after release() by an old receipt');
        Check::same($storage->release($current), expected: true, what: 'release() by the claim that owns the key');
    }

    public static function oldReceiptCannotWriteOverTheNewClaim(IdempotencyStorage $storage): void
    {
        [$old, $current] = self::takeAgain($storage);

        Check::same($storage->store($old, Fixtures::recordOf($old, body: 'late', statusCode: 500)), expected: false, what: 'store() by a receipt whose claim is gone');
        Check::same($storage->load($old->key), expected: null, what: 'load() after store() by an old receipt');

        $record = Fixtures::recordOf($current, body: 'current');
        Check::same($storage->store($current, $record), expected: true, what: 'store() by the claim that owns the key');
        Check::stored($storage, $record, 'load() after store() by the owner');
    }

    public static function oldReceiptCannotWriteOverTheNewRecord(IdempotencyStorage $storage): void
    {
        [$old, $current] = self::takeAgain($storage);
        $record = Fixtures::recordOf($current, body: 'current');
        $storage->store($current, $record);

        Check::same($storage->store($old, Fixtures::recordOf($old, body: 'late', statusCode: 500)), expected: false, what: 'store() by an old receipt over the new record');
        Check::same($storage->release($old), expected: false, what: 'release() by an old receipt of a key that holds a record');
        Check::stored($storage, $record, 'load() after late writes by an old receipt');
    }

    /**
     * @return array{IdempotencyClaim, IdempotencyClaim} the receipt of a released claim and the claim that holds the key now
     */
    private static function takeAgain(IdempotencyStorage $storage): array
    {
        $old = Fixtures::claim($storage);
        $storage->release($old);

        return [$old, Fixtures::claim($storage)];
    }
}
