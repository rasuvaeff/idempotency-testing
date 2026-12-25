<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting\Tests\Support;

/**
 * One way {@see DefectiveStorage} breaks the contract.
 */
enum Defect
{
    case LoadInventsARecord;
    case LoadServesAClaimAsARecord;
    case LoadServesExpiredRecords;
    case LoadExpiresRecordsEarly;
    case LoadDropsRepeatedHeaders;
    case LoadForgetsTheStatusCode;
    case LoadRewritesTheKey;
    case LoadRewritesTheFingerprint;
    case LoadMovesTheExpiry;
    case ClaimIgnoresTheClaimInFlight;
    case ClaimIgnoresTheRecord;
    case ClaimOfAnotherPayloadIgnoresTheClaimInFlight;
    case ClaimOfAnotherPayloadIgnoresTheRecord;
    case ClaimForgetsTheFingerprint;
    case ClaimForgetsTheKey;
    case ClaimRefusesEverything;
    case ClaimNeverExpires;
    case ClaimExpiresEarly;
    case ClaimDeadlineCountsFromTheFirstClaim;
    case ClaimsShareOneSlot;
    case KeysIgnoreCase;
    case RecordsIgnoreTheKeyCase;
    case TokenIsConstant;
    case TokenIsTheDeadline;
    case StoreIsAnUpsert;
    case StoreIgnoresTheToken;
    case StoreRefusesAFreeKey;
    case StoreRefusesADeadClaim;
    case StoreAcceptsAnotherKey;
    case StoreAcceptsAnotherPayload;
    case StoreRefusedStillWrites;
    case StoreKeepsTheClaim;
    case StoreAlwaysAnswersTrue;
    case StoreScrubsTheBody;
    case StoreCutsTheBody;
    case StoreDropsAnEmptyResponse;
    case ReleaseIgnoresTheToken;
    case ReleaseRemovesTheRecord;
    case ReleaseAlwaysAnswersTrue;
    case ReleaseAnswersFalse;
    case ReleaseKeepsTheClaim;
    case RefusedReleaseBreaksTheClaim;
    case ExpirySweepsEveryRecord;
    case TakeoverSweepsEveryClaim;
    case FingerprintNeverAnswers;
    case FingerprintOfTheLastClaim;
    case FingerprintOfTheFirstClaim;
    case FingerprintInventsAClaim;
    case FingerprintAnswersForARecord;
    case FingerprintSurvivesRelease;
    case DeadlineNeverAnswers;
    case DeadlineIsTheClaimMoment;
    case DeadlineOfTheLastClaim;
    case DeadlineOfTheFirstClaim;
    case DeadlineInventsAClaim;
    case DeadlineAnswersForARecord;
    case DeadlineSurvivesRelease;
}
