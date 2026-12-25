<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Tests;

use Rasuvaeff\Idempotency\IdempotencyFingerprint;
use Rasuvaeff\Idempotency\IdempotencyKey;
use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyResponse;
use Rasuvaeff\Idempotency\InMemoryIdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;
use Rasuvaeff\IdempotencyTesting\Internal\Check;
use Rasuvaeff\IdempotencyTesting\Internal\Fixtures;
use Rasuvaeff\IdempotencyTesting\Internal\ManualClock;
use Testo\Assert;
use Testo\Assert\ExpectNoAssertions;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

#[Test]
#[Covers(Check::class)]
#[Covers(Fixtures::class)]
#[Covers(ManualClock::class)]
final class CheckTest
{
    #[ExpectNoAssertions]
    public function equalValuesPass(): void
    {
        Check::same(1, 1, 'count');
        Check::moment(Fixtures::at(5), Fixtures::at(5)->setTimezone(new \DateTimeZone('Asia/Tokyo')), 'moment');
        Check::moment(null, null, 'moment');
        Check::record(self::record(), self::record(), 'record');
        Check::refuses(static fn() => throw new \InvalidArgumentException('no'), 'call');
    }

    #[DataProvider('mismatchProvider')]
    public function aMismatchIsReported(mixed $actual, mixed $expected, string $report): void
    {
        Assert::same(self::report(static fn() => Check::same($actual, $expected, 'value')), $report);
    }

    /**
     * @return iterable<string, array{mixed, mixed, string}>
     */
    public static function mismatchProvider(): iterable
    {
        yield 'strict' => [1, '1', 'value: expected "1", got 1'];
        yield 'zero is not hidden' => [0, false, 'value: expected false, got 0'];
        yield 'unicode and slashes are readable' => ['a/б', null, 'value: expected null, got "a/б"'];
        yield 'headers are printed as they are' => [['X-A' => ['1']], ['X-A' => ['1', '2']], 'value: expected {"X-A":["1","2"]}, got {"X-A":["1"]}'];
        yield 'a string of 80 bytes is printed' => [str_repeat('x', 80), '', 'value: expected "", got "' . str_repeat('x', 80) . '"'];
        yield 'a longer string is summarised' => [str_repeat('x', 81), '', 'value: expected "", got a string of 81 bytes'];
        yield 'invalid UTF-8 does not hide the report' => ["\xB1", '', 'value: expected "", got null'];
    }

    public function momentsAreReportedInUtc(): void
    {
        Assert::same(
            self::report(static fn() => Check::moment(Fixtures::at(1)->setTimezone(new \DateTimeZone('Asia/Tokyo')), null, 'expiresAt')),
            'expiresAt: expected null, got "2026-01-01 00:00:01"',
        );
    }

    #[DataProvider('fieldProvider')]
    public function everyStoredFieldIsCompared(IdempotencyRecord $actual, string $report): void
    {
        Assert::same(self::report(static fn() => Check::record($actual, self::record(), 'load()')), $report);
    }

    /**
     * @return iterable<string, array{IdempotencyRecord, string}>
     */
    public static function fieldProvider(): iterable
    {
        yield 'key' => [self::record(key: 'order-2'), 'load(), key: expected "order-1", got "order-2"'];
        yield 'fingerprint' => [self::record(fingerprint: 'b'), 'load(), fingerprint: expected "a", got "b"'];
        yield 'status code' => [self::record(statusCode: 500), 'load(), status code: expected 201, got 500'];
        yield 'headers' => [self::record(headers: []), 'load(), headers: expected {"X-A":["1"]}, got []'];
        yield 'body' => [self::record(body: 'other'), 'load(), body: expected "body", got "other"'];
        yield 'expiresAt' => [self::record(expiresAt: 9), 'load(), expiresAt: expected "2026-01-01 00:00:05", got "2026-01-01 00:00:09"'];
    }

    public function fingerprintsAreComparedByHash(): void
    {
        Assert::same(self::report(static fn() => Check::fingerprint(new IdempotencyFingerprint('a'), new IdempotencyFingerprint('a'), 'fingerprint')), null);
        Assert::same(
            self::report(static fn() => Check::fingerprint(new IdempotencyFingerprint('b'), new IdempotencyFingerprint('a'), 'claimedFingerprint()')),
            'claimedFingerprint(): expected "a", got "b"',
        );
        Assert::same(
            self::report(static fn() => Check::fingerprint(null, new IdempotencyFingerprint('a'), 'claimedFingerprint()')),
            'claimedFingerprint(): expected "a", got null',
        );
    }

    public function aMissingRecordIsReported(): void
    {
        $storage = new InMemoryIdempotencyStorage(new ManualClock());

        Assert::same(
            self::report(static fn() => Check::record(null, self::record(), 'load()')),
            'load(): the record is not in the storage',
        );
        Assert::same(
            self::report(static fn() => Check::stored($storage, self::record(), 'load() after store()')),
            'load() after store(): the record is not in the storage',
        );
    }

    public function aKeyThatShouldBeTakenIsReportedWhenItIsFree(): void
    {
        $storage = new InMemoryIdempotencyStorage(new ManualClock());

        Assert::same(
            self::report(static fn() => Check::taken($storage, 'order-1', 'claim() of a key in flight')),
            'claim() of a key in flight: the key was claimed',
        );
        // the probe itself claimed the key, so now it is taken
        Assert::same(self::report(static fn() => Check::taken($storage, 'order-1', 'claim()')), null);
        Assert::same($storage->claimedFingerprint(new IdempotencyKey('order-1'))?->hash, Fixtures::fingerprint()->hash);
    }

    public function theProbeOfATakenKeyUsesTheGivenPayload(): void
    {
        $storage = new InMemoryIdempotencyStorage(new ManualClock());

        self::report(static fn() => Check::taken($storage, 'order-9', 'claim()', 'another payload'));

        Assert::same($storage->claimedFingerprint(new IdempotencyKey('order-9'))?->hash, hash('sha256', 'another payload'));
    }

    public function aCallThatAcceptsWhatItMustRefuseIsReported(): void
    {
        Assert::same(
            self::report(static fn() => Check::refuses(static fn(): bool => true, 'store() of a foreign record')),
            'store() of a foreign record: expected an InvalidArgumentException, got none',
        );
    }

    public function anotherExceptionIsNotARefusal(): void
    {
        try {
            Check::refuses(static fn() => throw new \RuntimeException('the connection is gone'), 'store()');
            Assert::fail('The exception must reach the caller');
        } catch (\RuntimeException $e) {
            Assert::same($e->getMessage(), 'the connection is gone');
        }
    }

    public function fixturesAreWholeSecondsInUtc(): void
    {
        Assert::same(Fixtures::at(0)->format('Y-m-d H:i:s.u e'), '2026-01-01 00:00:00.000000 UTC');
        Assert::same(Fixtures::at(-90)->format('Y-m-d H:i:s'), '2025-12-31 23:58:30');
        Assert::same(Fixtures::at(Fixtures::RECORD_EXPIRES)->format('Y-m-d H:i:s'), '2026-01-02 00:00:00');
        Assert::same(Fixtures::key()->value, 'order-1');
        Assert::same(Fixtures::fingerprint()->hash, hash('sha256', 'payload'));
    }

    public function aRecordFixtureIsTheOutcomeOfItsClaim(): void
    {
        $storage = new InMemoryIdempotencyStorage(new ManualClock());
        $claim = Fixtures::claim($storage, 'order-3', 'p');
        $record = Fixtures::recordOf($claim);

        Assert::true($claim->covers($record));
        Assert::same($claim->key->value, 'order-3');
        Assert::same($claim->fingerprint->hash, hash('sha256', 'p'));
        Assert::same([$record->response->statusCode, $record->response->headers, $record->response->body], [201, ['Content-Type' => ['application/json']], '{"id":1}']);
        Assert::same($record->expiresAt->format('Y-m-d H:i:s'), '2026-01-02 00:00:00');
    }

    public function aClaimFixtureThatIsRefusedStopsTheScenario(): void
    {
        $storage = new InMemoryIdempotencyStorage(new ManualClock());
        Fixtures::claim($storage);

        Assert::same(
            self::report(static fn() => Fixtures::claim($storage)),
            'claim() of the free key "order-1": the key was refused',
        );
    }

    public function theClockStartsAtTheFirstMomentAndMovesWhereItIsTold(): void
    {
        $clock = new ManualClock();

        Assert::same($clock->now()->format('c'), '2026-01-01T00:00:00+00:00');

        $clock->moveTo(61);

        Assert::same($clock->now()->format('c'), '2026-01-01T00:01:01+00:00');
    }

    /**
     * @param array<string, list<string>> $headers
     */
    private static function record(
        string $key = 'order-1',
        string $fingerprint = 'a',
        int $statusCode = 201,
        array $headers = ['X-A' => ['1']],
        string $body = 'body',
        int $expiresAt = 5,
    ): IdempotencyRecord {
        return IdempotencyRecord::restore(
            new IdempotencyKey($key),
            new IdempotencyFingerprint($fingerprint),
            new IdempotencyResponse($statusCode, $headers, $body),
            Fixtures::at($expiresAt),
        );
    }

    /**
     * @param \Closure(): mixed $check
     */
    private static function report(\Closure $check): ?string
    {
        try {
            $check();
        } catch (ContractViolationException $e) {
            return $e->getMessage();
        }

        return null;
    }
}
