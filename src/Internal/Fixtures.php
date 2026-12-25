<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyFingerprint;
use Rasuvaeff\Idempotency\IdempotencyKey;
use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyResponse;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;

/**
 * Fixtures of the scenarios. Every moment is a whole second in UTC, so a
 * backend that stores seconds reads back exactly what was written.
 *
 * @internal
 */
final class Fixtures
{
    /** When a record of the scenarios expires, in seconds after the start. */
    public const int RECORD_EXPIRES = 86_400;

    public static function at(int $seconds): DateTimeImmutable
    {
        return (new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')))
            ->modify(sprintf('%+d seconds', $seconds));
    }

    public static function key(string $value = 'order-1'): IdempotencyKey
    {
        return new IdempotencyKey($value);
    }

    /**
     * A SHA-256 fingerprint, the shape the middleware produces.
     */
    public static function fingerprint(string $payload = 'payload'): IdempotencyFingerprint
    {
        return new IdempotencyFingerprint(hash('sha256', $payload));
    }

    /**
     * The outcome of the claim: a record under its key and fingerprint.
     *
     * @param array<string, list<string>> $headers
     */
    public static function recordOf(
        IdempotencyClaim $claim,
        string $body = '{"id":1}',
        int $statusCode = 201,
        array $headers = ['Content-Type' => ['application/json']],
        int $expiresAt = self::RECORD_EXPIRES,
    ): IdempotencyRecord {
        return IdempotencyRecord::restore(
            key: $claim->key,
            fingerprint: $claim->fingerprint,
            response: new IdempotencyResponse(statusCode: $statusCode, headers: $headers, body: $body),
            expiresAt: self::at($expiresAt),
        );
    }

    /**
     * A claim the scenario cannot go on without.
     */
    public static function claim(IdempotencyStorage $storage, string $key = 'order-1', string $payload = 'payload'): IdempotencyClaim
    {
        $claim = $storage->claim(self::key($key), self::fingerprint($payload));

        if (!$claim instanceof IdempotencyClaim) {
            throw new ContractViolationException(sprintf('claim() of the free key "%s": the key was refused', $key));
        }

        return $claim;
    }
}
