<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Tests\Support;

use Psr\Clock\ClockInterface;
use Rasuvaeff\Idempotency\ClaimedDeadlineProvider;
use Rasuvaeff\Idempotency\ClaimedFingerprintProvider;
use Rasuvaeff\Idempotency\IdempotencyClaim;
use Rasuvaeff\Idempotency\IdempotencyFingerprint;
use Rasuvaeff\Idempotency\IdempotencyKey;
use Rasuvaeff\Idempotency\IdempotencyRecord;
use Rasuvaeff\Idempotency\IdempotencyResponse;
use Rasuvaeff\Idempotency\IdempotencyStorage;

/**
 * A storage that meets the whole contract — records and claims that expire by
 * the clock, both optional capabilities — unless it is built with a
 * {@see Defect}. The scenarios are measured against it: each must pass
 * without a defect and each defect must trip at least one of them.
 */
final class DefectiveStorage implements IdempotencyStorage, ClaimedFingerprintProvider, ClaimedDeadlineProvider
{
    /** @var array<string, IdempotencyRecord> */
    private array $records = [];

    /** @var array<string, array{IdempotencyClaim, \DateTimeImmutable}> the claim and its deadline */
    private array $claims = [];

    private int $issued = 0;

    private ?string $lastClaimed = null;

    private ?string $firstClaimed = null;

    private ?\DateTimeImmutable $firstClaimAt = null;

    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $claimTtlSeconds,
        private readonly ?Defect $defect = null,
    ) {}

    #[\Override]
    public function load(IdempotencyKey $key): ?IdempotencyRecord
    {
        $slot = $this->slot($key);
        $claim = $this->claims[$slot] ?? null;

        if ($claim !== null) {
            if ($this->defect === Defect::LoadServesAClaimAsARecord) {
                return IdempotencyRecord::restore($key, $claim[0]->fingerprint, new IdempotencyResponse(0, [], ''), $claim[1]);
            }

            if ($this->isDead($claim[1])) {
                $this->dropClaims($slot);
            }
        }

        $record = $this->records[$this->recordKey($key)] ?? null;

        if ($record === null) {
            return $this->defect === Defect::LoadInventsARecord && $claim === null
                ? IdempotencyRecord::restore($key, new IdempotencyFingerprint('lost'), new IdempotencyResponse(200, [], ''), $this->clock->now()->modify('+1 hour'))
                : null;
        }

        $expired = $this->defect === Defect::LoadExpiresRecordsEarly
            ? $this->clock->now()->modify('+2 seconds') >= $record->expiresAt
            : $record->isExpired($this->clock);

        if ($expired && $this->defect !== Defect::LoadServesExpiredRecords) {
            if ($this->defect === Defect::ExpirySweepsEveryRecord) {
                $this->records = [];
            }

            unset($this->records[$this->recordKey($key)]);

            return null;
        }

        return $this->read($record);
    }

    #[\Override]
    public function claim(IdempotencyKey $key, IdempotencyFingerprint $fingerprint): ?IdempotencyClaim
    {
        if ($this->defect === Defect::ClaimRefusesEverything) {
            return null;
        }

        $slot = $this->slot($key);
        $current = $this->claims[$slot] ?? null;

        // A dead claim holds the key until load() notices it, as a row does
        // in a database: the middleware always reads before it claims.
        if ($current !== null && !$this->ignores($fingerprint, $current[0]->fingerprint, Defect::ClaimIgnoresTheClaimInFlight, Defect::ClaimOfAnotherPayloadIgnoresTheClaimInFlight)) {
            return null;
        }

        $record = $this->records[$this->recordKey($key, claiming: true)] ?? null;

        if ($record !== null && !$this->ignores($fingerprint, $record->fingerprint, Defect::ClaimIgnoresTheRecord, Defect::ClaimOfAnotherPayloadIgnoresTheRecord)) {
            return null;
        }

        $this->firstClaimAt ??= $this->clock->now();
        $from = $this->defect === Defect::ClaimDeadlineCountsFromTheFirstClaim ? $this->firstClaimAt : $this->clock->now();
        $deadline = $from->modify(sprintf('+%d seconds', match ($this->defect) {
            Defect::ClaimExpiresEarly => intdiv($this->claimTtlSeconds, 2),
            default => $this->claimTtlSeconds,
        }));
        $claim = new IdempotencyClaim(
            key: $this->defect === Defect::ClaimForgetsTheKey ? new IdempotencyKey('unknown') : $key,
            fingerprint: $this->defect === Defect::ClaimForgetsTheFingerprint ? new IdempotencyFingerprint('lost') : $fingerprint,
            token: match ($this->defect) {
                Defect::TokenIsConstant => 'token',
                Defect::TokenIsTheDeadline => $deadline->format('Y-m-d H:i:s'),
                default => 'claim-' . ++$this->issued,
            },
        );

        $this->claims[$slot] = [new IdempotencyClaim($key, $fingerprint, $claim->token), $deadline];
        $this->remembered[$slot] = [$fingerprint, $deadline];
        $this->lastClaimed = $slot;
        $this->firstClaimed ??= $slot;

        return $claim;
    }

    #[\Override]
    public function store(IdempotencyClaim $claim, IdempotencyRecord $record): bool
    {
        $sameKey = $claim->key->equals($record->key) || $this->defect === Defect::StoreAcceptsAnotherKey;
        $samePayload = $claim->fingerprint->equals($record->fingerprint) || $this->defect === Defect::StoreAcceptsAnotherPayload;

        if (!$sameKey || !$samePayload) {
            throw new \InvalidArgumentException('Idempotency record does not belong to the claim');
        }

        $slot = $this->slot($record->key);
        $current = $this->claims[$slot] ?? null;
        $owns = $current !== null && ($current[0]->token === $claim->token || $this->defect === Defect::StoreIgnoresTheToken);
        $free = $current === null && !isset($this->records[$this->recordKey($record->key)]);

        if ($owns && $this->defect === Defect::StoreRefusesADeadClaim && $this->isDead($current[1])) {
            $owns = false;
        }

        if ($free && $this->defect === Defect::StoreRefusesAFreeKey) {
            $free = false;
        }

        if (!$owns && !$free && $this->defect !== Defect::StoreIsAnUpsert) {
            if ($this->defect === Defect::StoreRefusedStillWrites) {
                $this->records[$this->recordKey($record->key)] = $record;
            }

            return $this->defect === Defect::StoreAlwaysAnswersTrue;
        }

        if ($this->defect !== Defect::StoreDropsAnEmptyResponse || $record->response->body !== '') {
            $this->records[$this->recordKey($record->key)] = $this->write($record);
        }

        if ($this->defect !== Defect::StoreKeepsTheClaim) {
            unset($this->claims[$slot]);
        }

        return true;
    }

    #[\Override]
    public function release(IdempotencyClaim $claim): bool
    {
        if ($this->defect === Defect::ReleaseAnswersFalse) {
            unset($this->claims[$this->slot($claim->key)]);

            return false;
        }

        $slot = $this->slot($claim->key);
        $current = $this->claims[$slot] ?? null;

        if ($this->defect === Defect::ReleaseRemovesTheRecord) {
            unset($this->records[$this->recordKey($claim->key)]);
        }

        if ($current === null || ($current[0]->token !== $claim->token && $this->defect !== Defect::ReleaseIgnoresTheToken)) {
            if ($current !== null && $this->defect === Defect::RefusedReleaseBreaksTheClaim) {
                $this->claims[$slot][0] = new IdempotencyClaim($current[0]->key, $current[0]->fingerprint, 'broken');
            }

            return $this->defect === Defect::ReleaseAlwaysAnswersTrue;
        }

        if ($this->defect !== Defect::ReleaseKeepsTheClaim) {
            unset($this->claims[$slot]);
        }

        return true;
    }

    #[\Override]
    public function claimedFingerprint(IdempotencyKey $key): ?IdempotencyFingerprint
    {
        if ($this->defect === Defect::FingerprintNeverAnswers) {
            return null;
        }

        if ($this->defect === Defect::FingerprintAnswersForARecord && isset($this->records[$this->recordKey($key)])) {
            return $this->records[$this->recordKey($key)]->fingerprint;
        }

        return $this->reported($key, Defect::FingerprintOfTheLastClaim, Defect::FingerprintOfTheFirstClaim, Defect::FingerprintSurvivesRelease, Defect::FingerprintInventsAClaim)[0] ?? null;
    }

    #[\Override]
    public function claimedDeadline(IdempotencyKey $key): ?\DateTimeImmutable
    {
        if ($this->defect === Defect::DeadlineNeverAnswers) {
            return null;
        }

        if ($this->defect === Defect::DeadlineAnswersForARecord && isset($this->records[$this->recordKey($key)])) {
            return $this->records[$this->recordKey($key)]->expiresAt;
        }

        $deadline = $this->reported($key, Defect::DeadlineOfTheLastClaim, Defect::DeadlineOfTheFirstClaim, Defect::DeadlineSurvivesRelease, Defect::DeadlineInventsAClaim)[1] ?? null;

        if ($deadline !== null && $this->defect === Defect::DeadlineIsTheClaimMoment) {
            return $deadline->modify(sprintf('-%d seconds', $this->claimTtlSeconds));
        }

        return $deadline;
    }

    /** @var array<string, array{IdempotencyFingerprint, \DateTimeImmutable}> the last claim of every key, alive or not */
    private array $remembered = [];

    /**
     * @return ?array{IdempotencyFingerprint, \DateTimeImmutable} the fingerprint and the deadline of the claim in flight
     */
    private function reported(IdempotencyKey $key, Defect $last, Defect $first, Defect $sticky, Defect $invented): ?array
    {
        $slot = match ($this->defect) {
            $last => $this->lastClaimed ?? $this->slot($key),
            $first => $this->firstClaimed ?? $this->slot($key),
            default => $this->slot($key),
        };
        $claim = $this->claims[$slot] ?? null;

        if ($claim === null) {
            if ($this->defect === $invented && !isset($this->remembered[$slot])) {
                return [new IdempotencyFingerprint('lost'), $this->clock->now()];
            }

            return $this->defect === $sticky ? ($this->remembered[$slot] ?? null) : null;
        }

        return [$claim[0]->fingerprint, $claim[1]];
    }

    /**
     * Whether the claim passes over what holds the key: always with the
     * first defect, only for another payload with the second.
     */
    private function ignores(IdempotencyFingerprint $asked, IdempotencyFingerprint $holder, Defect $always, Defect $forAnotherPayload): bool
    {
        return $this->defect === $always || ($this->defect === $forAnotherPayload && !$asked->equals($holder));
    }

    private function slot(IdempotencyKey $key): string
    {
        return match ($this->defect) {
            Defect::ClaimsShareOneSlot => 'the only slot',
            Defect::KeysIgnoreCase => strtolower($key->value),
            default => $key->value,
        };
    }

    /**
     * The key a record is kept under: folded to lower case with the defects,
     * one of which folds everywhere and the other everywhere but in the check
     * a claim makes.
     */
    private function recordKey(IdempotencyKey $key, bool $claiming = false): string
    {
        $folds = $this->defect === Defect::KeysIgnoreCase || ($this->defect === Defect::RecordsIgnoreTheKeyCase && !$claiming);

        return $folds ? strtolower($key->value) : $key->value;
    }

    private function isDead(\DateTimeImmutable $deadline): bool
    {
        return $this->defect !== Defect::ClaimNeverExpires && $this->clock->now() >= $deadline;
    }

    private function dropClaims(string $slot): void
    {
        if ($this->defect === Defect::TakeoverSweepsEveryClaim) {
            $this->claims = [];
        }

        unset($this->claims[$slot]);
    }

    private function write(IdempotencyRecord $record): IdempotencyRecord
    {
        $body = match ($this->defect) {
            Defect::StoreScrubsTheBody => mb_scrub($record->response->body, 'UTF-8'),
            Defect::StoreCutsTheBody => substr($record->response->body, 0, 65_535),
            default => $record->response->body,
        };

        return IdempotencyRecord::restore(
            $record->key,
            $record->fingerprint,
            new IdempotencyResponse($record->response->statusCode, $record->response->headers, $body),
            $record->expiresAt,
        );
    }

    private function read(IdempotencyRecord $record): IdempotencyRecord
    {
        $headers = $record->response->headers;

        if ($this->defect === Defect::LoadDropsRepeatedHeaders) {
            $headers = array_map(static fn(array $values): array => \array_slice($values, 0, 1), $headers);
        }

        return IdempotencyRecord::restore(
            $this->defect === Defect::LoadRewritesTheKey ? new IdempotencyKey('unknown') : $record->key,
            $this->defect === Defect::LoadRewritesTheFingerprint ? new IdempotencyFingerprint('lost') : $record->fingerprint,
            new IdempotencyResponse(
                $this->defect === Defect::LoadForgetsTheStatusCode ? 200 : $record->response->statusCode,
                $headers,
                $record->response->body,
            ),
            $this->defect === Defect::LoadMovesTheExpiry ? $record->expiresAt->modify('+1 second') : $record->expiresAt,
        );
    }
}
