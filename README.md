# RideBuddy

Monthly school-run carpool platform for Yangon. **PHP 8 + MySQL 8 (PDO, JSON REST)** backend on XAMPP, **React 18 + Vite** frontend.
All 10 build phases are included. See `docs/` for security, deployment and testing notes.

```
ridebuddy/
  database/   schema.sql  seed.sql          ← import both (phpMyAdmin or mysql CLI)
  backend/    public/index.php (router)  src/{Core,Services,Controllers}  cli/{cleanup,seed_extra}.php  tests/
  frontend/   Vite + React app (src/{api,auth,components,layouts,pages,admin,i18n,styles,test})
  docs/       SECURITY.md  DEPLOYMENT.md  TESTING.md
```

## Run it (XAMPP, Windows)
1. Copy this folder to `C:\xampp\htdocs\ridebuddy`. Start **Apache** and **MySQL** in XAMPP.
2. For a fresh install, phpMyAdmin → **Import** `database/schema.sql`, then `database/seed.sql`. `schema.sql` recreates the RideBuddy database; do not run it on an existing database. For an existing RideBuddy database, apply any unapplied files in `database/migrations/` in numeric order.
3. Create the private config **outside** the web root: copy `backend/config/config.example.php` to `C:\xampp\ridebuddy-private\config.php` (a sibling of `htdocs`). Set `secret_key` to 64 random hex characters (`php -r "echo bin2hex(random_bytes(32));"`). Keep `env=development`, `sms.driver=demo`, `demo_gps=true` for the demo.
4. Seed demo roster + sample documents: `C:\xampp\php\php.exe backend\cli\seed_extra.php` (run once; needs `RIDEBUDDY_CONFIG` env var only if your config is elsewhere).
5. API check: http://localhost/ridebuddy/backend/public/api/health → `{"ok":true,...}`
6. Frontend: `cd frontend && npm install && npm run dev` → http://localhost:5173 (Vite proxies `/api` to XAMPP; edit `vite.config.js` if your folder name differs). Admin app: http://localhost:5173/admin

## Demo accounts (development only; password `Demo#2026pass`, SMS code `123456`)
| Phone / email | Who |
|---|---|
| 09770000001 | **Daw Hnin Si**: parent, fully verified **driver**, child Maung Maung, group "Bahan Morning Run" |
| 09770000002 | U Kyaw Zin: second parent, child Hnin Hnin (member, not a driver) |
| 09770000003 | Thiri Aye: adult student (19) |
| 09770000004 | Ma Su Su: parent aged 22; identity pending review (shows the admin flags, not driver-eligible) |
| reviewer@ / safety@ / admin@ridebuddy.test | Staff (reviewer, safety officer, super admin). First sign-in shows a TOTP key to add to Google Authenticator/Authy |

**Demo script (3 min):** log in as Daw Hnin Si → Group → *Bahan Morning Run* → **Start demo trip** (simulated GPS) → in a second browser (private window) log in as U Kyaw Zin: Home shows live "min from school", Open live map, *Show code*; back as the driver tap *Picked up* then *Drop off* and type that code. Stop the simulation (close the driver tab) and ~20 s later the parent view switches to the grey "Last known location" state.

## Phases → what is where
| # | Phase | Main files |
|---|---|---|
| 1 | Foundation, auth, token handling, `driver_eligible` | `Core/*`, `Services/{Auth,Otp,RateLimiter,Eligibility}`, `AuthController` |
| 2 | Verification, uploads, admin queues, audit/access logs, staff TOTP | `VerificationController`, `AdminController`, `Services/{Storage,Totp,Audit}`, `admin/AdminApp.jsx` |
| 3 | Children, guardianship (school OTP / document), home location, adult-student link | `ChildrenController`, `ChildrenPage` |
| 4 | School search, matching/ranking, presence | `DiscoveryController`, `Services/{Ranking,Geo}`, `FindRidePage` |
| 5 | Notifications (bell, deep links, polling) | `NotificationController`, `NotificationBell` |
| 6 | Adult messaging, requests, blocks, reports | `MessageController`, `ReportController`, `ChatPage` |
| 7 | Groups, agreements, cost split, seats, rota, daily confirmation | `GroupController`, `Services/Cost`, `GroupPage` |
| 8 | Live trips, GPS, drop-off codes, share links, SOS, demo GPS | `TripController`, `Services/{TripState,TripAccess}`, `TripPage`, `SharePage` |
| 9 | Consents, retention job, export, deletion | `PrivacyController`, `cli/cleanup.php`, `PrivacyPage` |
| 10 | Tests, hardening review, docs | `backend/tests/*`, `frontend/src/test`, `docs/*` |

## API summary
Responses: `{ok, data, server_time}` or `{ok:false, error:{code,message,fields}}`. Header `X-Auth-Token`. Statuses: 400/422 validation, 401, 403, 404, 409, 429, 500.
Everything is routed in `backend/public/index.php` (one table, easy to read). Groups: `/auth/*`, `/me/*`, `/verification/*`, `/vehicles`, `/children/*`, `/schools/search`, `/locations/search`, `/matches`, `/notifications/*`, `/conversations/*`, `/blocks`, `/reports`, `/groups/*`, `/trips/*`, `/routes/*`, `/home`, `/share/{token}` (public, read-only), `/privacy/*`, `/admin/*` (staff tokens only; a user token is rejected there and vice versa).
Example: `curl -X POST http://localhost/ridebuddy/backend/public/api/auth/login -H "Content-Type: application/json" -d '{"phone":"09770000001","password":"Demo#2026pass"}'`

## Scheduled job
`php backend/cli/cleanup.php` hourly (Windows Task Scheduler / cron): deletes expired messages, old GPS points, expired documents, tokens, OTPs, share links; marks expired verifications; anonymises accounts after the deletion grace period.

## Tests
`php backend/tests/UnitTest.php` · `php backend/tests/EligibilityTest.php` · `php backend/tests/smoke.php <api-url>` (85 end-to-end checks) · `php backend/tests/race.php` · `cd frontend && npm test`. Details in `docs/TESTING.md`.

## Decisions to confirm
- **No Three.js on the landing page.** Earlier you chose to remove the 3D scene because it slowed the site, so the hero uses a light SVG family car that drives across as you scroll (GSAP + Lenis). Say the word if you want Three.js back.
- **Minors never self-register.** Under-18 children are profiles created by a guardian; a parent may optionally create a limited login for them (phone confirmed by OTP). Students 18–20 can sign up themselves.
- `verifications` is one table keyed by (user, layer) instead of one table per layer; duplicate ID/licence numbers are flagged for reviewers and block approval.
- Language: use the **မြန်မာ / English** button to switch languages. The selection is saved in this browser; Burmese interface text uses the `frontend/src/i18n/my.js` catalog, with English fallback for untranslated text and server-generated messages.
- SMS: only the DEMO provider works; `HttpSms` is a stub for your chosen gateway.
