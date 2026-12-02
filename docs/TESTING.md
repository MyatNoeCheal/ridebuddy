# Testing

| Suite | Command | Needs | Covers |
|---|---|---|---|
| Unit (PHP) | `php backend/tests/UnitTest.php` | nothing | TOTP RFC 6238 vector, cost split, seats, distance bands, contact filter, ranking, GPS live/stale rule, name masking, AES-GCM, ID hashing |
| Eligibility (PHP) | `php backend/tests/EligibilityTest.php` | nothing | every `driver_eligible` rule |
| API smoke (PHP) | `php backend/tests/smoke.php http://localhost:8081/api` | fresh DB + `seed_extra.php`, server running (`php -S localhost:8081 index.php` inside `backend/public`), config with `demo_gps=true`, `RIDEBUDDY_CONFIG` | 85 checks: auth/OTP, eligibility, uploads, admin TOTP + permissions + flags + decisions + document purge + audit, guardianship, matching privacy, messaging rules, groups, trips, drop-off codes, share links, stale GPS, suspensions, auto-suspension, export, cleanup job |
| Race (PHP) | `PHP_CLI_SERVER_WORKERS=4 php -S localhost:8082 index.php` then `php backend/tests/race.php` | fresh DB | two parents claim the last seat simultaneously → exactly one wins |
| Pages (JS) | `cd frontend && npm test` | server on :8081 (override with `RB_API`) + fresh DB | renders landing, login, redirect guard, share, home, find, chat, groups, profile, children, privacy, admin login against the live API |

Reset the DB between runs: `mysql -u root < database/schema.sql && mysql -u root < database/seed.sql && php backend/cli/seed_extra.php`.

**Last results (author's sandbox: PHP 8.3, MariaDB 10.11, Node 22):** unit 16/16, eligibility 10/10, smoke 85/85, race pass, pages 12/12, `vite build` ok.

**Not yet covered (manual checks needed):** visual QA in real browsers/phones at 360/390/768/1280 px, real GPS on a phone, MySQL 8 (tests ran on MariaDB), Burmese text rendering, screen-reader pass, load testing.

## Accessibility checklist (what was built in; verify by hand)
Visible focus ring on all controls · 48–54 px touch targets · labelled inputs with `aria-invalid`/`role=alert` errors · OTP group labelled · bottom sheets are `role=dialog` with Escape to close · live status uses `aria-live` · map has a text summary for screen readers · stale GPS is stated in words, not colour alone · `prefers-reduced-motion` disables animation · fluid type with `clamp()`.
