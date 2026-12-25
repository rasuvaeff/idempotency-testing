# Changelog

## 0.3.0 — 2026-12-25

- **Breaking: needs `rasuvaeff/idempotency` ^1.0.** The storage contract did not change between 0.1 and 1.0, so the scenarios are the same.

## 0.2.0 — 2026-12-25

- A scenario for exact comparison in the group every storage runs: keys that differ only in case are different keys. 22 scenarios in `scenarios()` and 37 in all now. A storage on a MySQL or MariaDB table whose `key` column is a `varchar` under the default collation passes 0.1 and fails this one (#2).

## 0.1.0 — 2026-12-25

- Initial release: 36 scenarios for storages of `rasuvaeff/idempotency` ^0.1 in five groups — 21 for every `IdempotencyStorage`, 4 for record expiry, 7 for the takeover of a claim past its deadline, 2 for `ClaimedFingerprintProvider` and 2 for `ClaimedDeadlineProvider` — with no test framework dependency.
