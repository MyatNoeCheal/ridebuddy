# Security review (Phase 10)

| Area | What is implemented | Where |
|---|---|---|
| SQL injection | PDO prepared statements everywhere, emulation off; only server-built `IN (…)` lists use cast integers | `Core/Db.php` |
| AuthN | 32-byte random bearer token, only SHA-256 stored, 14-day expiry (staff 8 h), per-device row, revocable; password reset revokes all sessions | `Services/Auth.php` |
| Brute force | Login throttle per phone and per IP; OTP: 5-min expiry, 5 attempts, single use, 5 sends/hour, HMAC-hashed; constant-time compare; dummy hash for unknown accounts | `RateLimiter`, `Otp` |
| AuthZ | Backend checks every request: `Guard::*`, ownership via `guardianOf`, `TripAccess::participates`, `requireStaff(roles)`. Staff and user tokens are not interchangeable | `Services/Guard.php` |
| Driver eligibility | One function, recomputed from DB (age ≥ 25 from **ID-confirmed** birthdate, verified layers, expiry, guardianship, approved vehicle, no suspension); reused for create group / add driver / volunteer / rota / start trip | `Services/Eligibility.php` |
| Minors | Age from birthdate each time; `Guard::adult` blocks messaging, search, presence for under-18; matching query excludes under-18 and minors never appear | `Guard`, `DiscoveryController` |
| Privacy of location | Home coordinates never returned to others; distance only as band; share link shows one child's first name | `Geo`, `TripController::publicView` |
| Uploads | `finfo` MIME allow-list (jpg/png/pdf), 5 MB, random 40-hex names, outside web root, mode 0640, never executed | `Services/Storage.php` |
| Document delivery | Staff-only endpoint, `Cache-Control: no-store`, `X-Content-Type-Options: nosniff`, every view logged | `AdminController::document` |
| Audit | `audit_log` append-only via DB triggers; `document_access_log` for every document and message-thread read | schema.sql, `Audit` |
| Messaging | Request-first, adult-only, rate-limited, 500-char limit, contact-detail filter until same active group, block/report, scheduled deletion; admin reads only through a report, logged | `MessageController` |
| Secrets | Config outside web root; demo SMS/GPS refused unless `env=development` and localhost; production refuses weak key and non-HTTPS | `Core/Config.php` |
| CORS | Locked to `app_origin` | `Core/Http.php` |
| Errors | 500s return a generic message; details only in server log; no tokens/OTP/documents logged | `public/index.php` |
| XSS | React escapes output; no `dangerouslySetInnerHTML` anywhere | frontend |
| CSRF | Bearer header in `sessionStorage` (not cookies), so cross-site requests carry no credentials |  |
| Races | Group seat join/accept run in a transaction with `SELECT … FOR UPDATE` on the group row (verified by `tests/race.php`); drop-off codes locked `FOR UPDATE`, attempt-limited, single use | `GroupController`, `TripController` |

## Known gaps / to do before production
- Put the site behind HTTPS and add `Strict-Transport-Security`, `Content-Security-Policy`, `X-Frame-Options` at the web server (see DEPLOYMENT.md).
- Real SMS gateway (`HttpSms`), SMS cost-abuse monitoring per IP.
- Public share endpoint is protected by token entropy only; add IP rate limiting at the proxy.
- Staff password policy / lockout reset UI, and TOTP recovery codes are not implemented.
- Tokens in `sessionStorage` are exposed to any XSS; keep dependencies updated and add a CSP.
- No malware scanning of uploads (type-checked only).
- Penetration test and privacy/legal review (Myanmar data-protection obligations, terms text) are still needed.
