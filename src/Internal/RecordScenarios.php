<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyStorage;

/**
 * Finishing a claim with its record.
 *
 * @internal
 */
final class RecordScenarios
{
    public static function storedRecordIsReadBackUnchanged(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $headers = ['X-Trace' => ['a "quoted" /path?x=1&y=2', 'б']];
        $record = Fixtures::recordOf($claim, body: '{"id":7,"name":"Жанна"}', statusCode: 202, headers: $headers);

        Check::same($storage->store($claim, $record), expected: true, what: 'store() by the claim that owns the key');
        Check::stored($storage, $record, 'load() after store()');
    }

    public static function emptyResponseIsKept(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim, body: '', statusCode: 204, headers: []);

        $storage->store($claim, $record);

        Check::stored($storage, $record, 'load() of a response with no body and no headers');
    }

    public static function binaryBodyIsKeptByteForByte(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim, body: "\x00\xFF\xFE\x80binary\x00\xC3\x28");

        $storage->store($claim, $record);

        Check::stored($storage, $record, 'load() of a body that is not valid UTF-8');
    }

    public static function largeBodyIsKeptWhole(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim, body: str_repeat('0123456789abcdef', 6_000));

        $storage->store($claim, $record);

        Check::stored($storage, $record, 'load() of a body of 96,000 bytes');
    }

    public static function finishedKeyIsNotClaimedAgain(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim);
        $storage->store($claim, $record);

        Check::same($storage->claim(Fixtures::key(), Fixtures::fingerprint()), expected: null, what: 'claim() of a key that holds a record');
        Check::same($storage->claim(Fixtures::key(), Fixtures::fingerprint('another payload')), expected: null, what: 'claim() of a key that holds a record, with another payload');
        Check::stored($storage, $record, 'load() after refused claims');
    }

    public static function releaseAfterStoreLeavesTheRecord(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim);
        $storage->store($claim, $record);

        Check::same($storage->release($claim), expected: false, what: 'release() of a claim that was finished');
        Check::stored($storage, $record, 'load() after release() of a finished claim');
    }

    public static function claimIsFinishedOnce(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $record = Fixtures::recordOf($claim, body: 'first');
        $storage->store($claim, $record);

        Check::same($storage->store($claim, Fixtures::recordOf($claim, body: 'second', statusCode: 500)), expected: false, what: 'a second store() of the same claim');
        Check::stored($storage, $record, 'load() after a second store()');
    }

    public static function recordOfAnotherKeyIsRefused(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage, 'order-1');
        $foreign = IdempotencyRecord::restore(
            key: Fixtures::key('order-2'),
            fingerprint: $claim->fingerprint,
            response: Fixtures::recordOf($claim)->response,
            expiresAt: Fixtures::at(Fixtures::RECORD_EXPIRES),
        );

        Check::refuses(static fn(): bool => $storage->store($claim, $foreign), 'store() of a record under another key');
        Check::same($storage->load(Fixtures::key('order-2')), expected: null, what: 'load() of the other key after the refused store()');
        Check::same($storage->load(Fixtures::key('order-1')), expected: null, what: 'load() of the claimed key after the refused store()');
        Check::same($storage->release($claim), expected: true, what: 'release() after the refused store()');
    }

    public static function recordOfAnotherPayloadIsRefused(IdempotencyStorage $storage): void
    {
        $claim = Fixtures::claim($storage);
        $foreign = IdempotencyRecord::restore(
            key: $claim->key,
            fingerprint: Fixtures::fingerprint('another payload'),
            response: Fixtures::recordOf($claim)->response,
            expiresAt: Fixtures::at(Fixtures::RECORD_EXPIRES),
        );

        Check::refuses(static fn(): bool => $storage->store($claim, $foreign), 'store() of a record with another fingerprint');
        Check::same($storage->load($claim->key), expected: null, what: 'load() after the refused store()');
        Check::same($storage->release($claim), expected: true, what: 'release() after the refused store()');
    }
}
