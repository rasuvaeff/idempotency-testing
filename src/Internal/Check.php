<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Internal;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyFingerprint;
use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyStorage;
use Rasuvaeff\IdempotencyTesting\ContractViolationException;

/**
 * @internal
 */
final class Check
{
    public static function same(mixed $actual, mixed $expected, string $what): void
    {
        if ($actual !== $expected) {
            throw new ContractViolationException(sprintf(
                '%s: expected %s, got %s',
                $what,
                self::export($expected),
                self::export($actual),
            ));
        }
    }

    public static function moment(?DateTimeImmutable $actual, ?DateTimeImmutable $expected, string $what): void
    {
        self::same(self::utc($actual), self::utc($expected), $what);
    }

    /**
     * Every field a storage persists.
     */
    public static function record(?IdempotencyRecord $actual, IdempotencyRecord $expected, string $what): void
    {
        if (!$actual instanceof IdempotencyRecord) {
            throw new ContractViolationException(sprintf('%s: the record is not in the storage', $what));
        }

        self::same($actual->key->value, $expected->key->value, $what . ', key');
        self::same($actual->fingerprint->hash, $expected->fingerprint->hash, $what . ', fingerprint');
        self::same($actual->response->statusCode, $expected->response->statusCode, $what . ', status code');
        self::same($actual->response->headers, $expected->response->headers, $what . ', headers');
        self::same($actual->response->body, $expected->response->body, $what . ', body');
        self::moment($actual->expiresAt, $expected->expiresAt, $what . ', expiresAt');
    }

    /**
     * What the storage holds under the key of $expected is $expected.
     */
    public static function stored(IdempotencyStorage $storage, IdempotencyRecord $expected, string $what): void
    {
        self::record($storage->load($expected->key), $expected, $what);
    }

    public static function fingerprint(?IdempotencyFingerprint $actual, IdempotencyFingerprint $expected, string $what): void
    {
        self::same($actual?->hash, $expected->hash, $what);
    }

    /**
     * The key is taken: a second claim under it is refused.
     */
    public static function taken(IdempotencyStorage $storage, string $key, string $what, string $payload = 'payload'): void
    {
        if ($storage->claim(Fixtures::key($key), Fixtures::fingerprint($payload)) instanceof IdempotencyClaim) {
            throw new ContractViolationException(sprintf('%s: the key was claimed', $what));
        }
    }

    /**
     * The call refuses its arguments with an `InvalidArgumentException`.
     *
     * @param Closure(): mixed $call
     */
    public static function refuses(Closure $call, string $what): void
    {
        try {
            $call();
        } catch (\InvalidArgumentException) {
            return;
        }

        throw new ContractViolationException(sprintf('%s: expected an InvalidArgumentException, got none', $what));
    }

    private static function utc(?DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function export(mixed $value): string
    {
        if (\is_string($value) && \strlen($value) > 80) {
            return sprintf('a string of %d bytes', \strlen($value));
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? get_debug_type($value) : $json;
    }
}
