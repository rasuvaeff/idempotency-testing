<?php

declare(strict_types=1);

namespace Rasuvaeff\IdempotencyTesting;

/**
 * A storage did not do what the contract of `rasuvaeff/idempotency` requires.
 * The message names what was expected and what the storage answered.
 *
 * @api
 */
final class ContractViolationException extends \RuntimeException {}
