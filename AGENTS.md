# AGENTS.md — idempotency-testing

Guidance for AI agents working on this package. Read before changing code.

## What this is

Contract checks for storages of `rasuvaeff/idempotency`, as named scenarios
that need no test framework. Namespace: `Rasuvaeff\IdempotencyTesting`.

Public API:
- `StorageContract::scenarios()`, `expiryScenarios()`, `takeoverScenarios()`,
  `fingerprintScenarios()`, `deadlineScenarios()` — the five groups.
- `StorageContract::CLAIM_TTL_SECONDS` — the claim TTL two groups expect.
- `StorageScenario` — `$name`, `run(Closure $factory)`.
- `ContractViolationException`.

Everything under `Internal\` is `@internal`: the scenario bodies
(`ClaimScenarios`, `RecordScenarios`, `FenceScenarios`, `ExpiryScenarios`,
`TakeoverScenarios`, `ProviderScenarios`), the `Check` helpers, the `Fixtures`
and `ManualClock`.

## Golden rules

1. **Verification is mandatory.** Never claim "done" without a fresh green
   `composer build`. "Should work" does not count.
2. **No suppressions.** No `@psalm-suppress`, no baseline. Fix the root cause.
3. **A check must be able to fail.** Every check in a scenario needs a defect
   in `tests/Support/DefectiveStorage.php` that trips it first. A check that
   no defect reaches is removed or reordered, not kept "to be safe": the
   mutation gate treats it as a surviving `MethodCallRemoval`.
4. **Preserve the public contract.** A scenario name is public: consumers see
   it as a data-set name. Update README + tests with any API change.

## Commands

No PHP/Composer on the host — run in Docker via the `composer:2` image.

```bash
docker run --rm -v "$PWD":/app -w /app composer:2 composer build
docker run --rm -v "$PWD":/app -w /app composer:2 composer cs:fix
docker run --rm -v "$PWD":/app -w /app composer:2 composer psalm
docker run --rm -v "$PWD":/app -w /app composer:2 composer test
docker run --rm -v "$PWD":/app -w /app composer:2 composer release-check
```

Or with Make:

```bash
make build
make cs-fix
make psalm
make test
make test-coverage
make mutation
make release-check
```

`make test-coverage` and `make mutation` bootstrap `pcov` inside the
`composer:2` container because the base image has no coverage driver.

## Invariants & gotchas

- **A group is defined by what a storage can be asked, not by a topic.**
  `scenarios()` moves no time, so a storage without a clock passes it.
  A scenario that calls `ManualClock::moveTo()` belongs to `expiryScenarios()`
  (records), `takeoverScenarios()` (claims) or `deadlineScenarios()`. Putting
  it into `scenarios()` breaks every storage that leaves expiry to its
  backend; `rasuvaeff/idempotency-redis` is the one to check against.
- **Expiry is probed a second before and a second after, never at the
  boundary.** A storage may keep a fraction in the deadline, as
  `rasuvaeff/idempotency-pdo` does for its token, and then it expires inside
  the second, not at its start.
- **A scenario reads before it claims an expired key.** The middleware calls
  `load()` and then `claim()`, and a database storage notices a dead row only
  in `load()`. `tests/Support/DefectiveStorage` behaves the same way on
  purpose: its `claim()` refuses a key whose dead claim nobody has read yet,
  so a scenario that drops the `load()` fails against it.
- **Tokens must differ between two claims of one key even with no time
  between them.** The "old receipt" scenarios release a claim and take the key
  again at the same clock reading. A storage that derives the token from the
  deadline alone fails them; that is the defect `TokenIsTheDeadline`.
- **Keys are compared exactly.** "keys that differ only in case are different
  keys" fails on a MySQL or MariaDB table whose `key` column is a `varchar`
  under the default collation; that is the defect it exists to catch. Do not
  relax it to make such a table pass.
- **`tests/fixtures/defect-reports.json` pins the whole matrix**: which
  scenarios every defect trips and with what report. After a deliberate
  change regenerate it with `UPDATE_DEFECT_REPORTS=1 composer test` and read
  the diff; an unexpected line there is a scenario that changed its meaning.
- **`everyDefectIsCaughtAndEveryScenarioCanFail` holds both directions**: a
  new defect must trip a scenario, a new scenario needs a defect it alone or
  first catches.
- Fixtures are whole seconds in UTC; fingerprints are SHA-256 hex, the shape
  the middleware produces and the width a database column is sized for.
- The package requires nothing but the core and `psr/clock`. Do not add a
  test framework, a PSR-7 implementation or a database driver to `require`.
- Code: `declare(strict_types=1)`, explicit types, `#[\Override]`.
- `examples/` is part of the public contract: keep scripts runnable and update
  `examples/README.md` when example usage changes.
- **CI workflows are SHA-pinned.** Every `uses:` in `.github/workflows/*.yml`
  references a 40-char commit SHA with a `# vN` trailing comment
  (e.g. `actions/checkout@<sha> # v4`). Never revert to floating `@vN` tags.
  Updates go through Dependabot, which bumps the SHA and preserves the comment.
  Workflows also carry `permissions: { contents: read }` at workflow level and
  `persist-credentials: false` on every `actions/checkout` step. Verify with
  `zizmor --persona=auditor .github/` — must report no `unpinned-uses`,
  `excessive-permissions`, or `artipacked` findings.

## When you finish

- Update `README.md` **and `README.ru.md`** (both languages, same commit;
  and `examples/` if usage changed); update `CHANGELOG.md` when releasing.
- Re-run `composer build`; if the change affects public API or release safety,
  also run `make release-check`. Paste the output.
