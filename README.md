# Ophthalmology EMR — Patient Chart Module

A public reference implementation of an ophthalmology patient chart. It demonstrates how a clinician records findings for each eye, signs an examination, and corrects it without changing the original. A registrar can look up demographics but cannot access clinical records.

**This is a demonstration with synthetic data.** It is not a clinical system, a clinical decision tool, or a claim of regulatory compliance. Do not enter real patient information.

## Hosted demo

Open the live demo: **[https://45.90.34.38/](https://45.90.34.38/)**.

| Demo account | Access |
|---|---|
| `clinician@example.test` | Review assigned charts and record, sign, and amend an exam |
| `registrar@example.test` | Review demographics without clinical results |

**Password for both demo accounts:** `DemoVision2026!`

The hosted demo is shared. Any records you create may be visible to others using the same account. See the [walkthrough](#three-minute-walkthrough) for the suggested scenario.

## Run the demo locally

Start Docker Desktop (or another Docker engine with Compose). Create a local, untracked `.env.local` with three distinct values. Use hexadecimal values for `APP_SECRET` and `DB_PASSWORD` so the database password requires no URL escaping. Choose a demo login password of 12–72 bytes.

On Windows PowerShell, generate those values with:

```powershell
@(
  "APP_SECRET=$([guid]::NewGuid().ToString('N'))$([guid]::NewGuid().ToString('N'))"
  "DB_PASSWORD=$([guid]::NewGuid().ToString('N'))"
  "DEMO_PASSWORD=$([guid]::NewGuid().ToString('N'))"
) | Set-Content -Encoding ascii .env.local
```

Keep that file for subsequent runs; changing the database password in it does not change the password already stored in the Compose volume.

```text
docker compose --env-file .env.local up --build -d
docker compose --env-file .env.local exec app php bin/console doctrine:migrations:migrate --no-interaction
docker compose --env-file .env.local exec app php bin/console app:seed-demo
```

Open [http://127.0.0.1:8080](http://127.0.0.1:8080) and use the `DEMO_PASSWORD` value from your local file:

| Account | Visible records |
|---|---|
| `clinician@example.test` | Jules Avery and Sasha Lin, including examinations |
| `second.clinician@example.test` | Morgan Vale, including examinations |
| `registrar@example.test` | Demographics for all three synthetic patients |

### Three-minute walkthrough

1. Sign in as the first clinician and open **Jules Avery**. Review the existing signed exam in the history.
2. Select **New examination**. Record Snellen denominators `25` (OD) and `30` (OS), and pressures `14` and `16` mmHg. Save the draft, then sign and confirm it.
3. Use **Add amendment** to change one measurement and enter a reason. The signed copy and the correction remain visible separately.
4. Sign out and sign in as the registrar. Confirm the same patient chart shows demographics only.

## Engineering decisions

- **Symfony 7.4 LTS, PHP 8.4+, Doctrine DBAL, PostgreSQL 16.** The API is a modular monolith. DBAL makes the row locks, conflict handling and audit transaction visible without spreading those details into controllers.
- **Record-level access.** Staff sessions use signed-in identities and CSRF tokens, with login throttling. Clinician reads and writes are scoped server-side to patient assignment. A request for an unassigned patient returns `404`; registrars have no permission for exam mutations.
- **Concurrency and history.** A partial unique index allows only one draft per patient. A row lock and explicit revision reject stale writes with `409`. Signing locks the record at the application boundary; a correction inserts a separate amendment. Every successful write and its audit event commit together. There are no normal API routes for editing signed rows, deleting records, or modifying audit events.
- **Bounded reads.** Listings use cursor pagination. Exam history loads amendments for the selected page in one batch. PostgreSQL indexes cover assignment lookup, exam history, the single-draft constraint and amendment lookups. The demo uses literal substring search rather than a full-text index.
- **React and TypeScript.** The same-origin UI distinguishes right (OD) and left (OS) eye readings, treats draft and signed states differently, and surfaces API validation and conflicts.

## REST API

`GET /api/session` returns staff identity and the applicable CSRF token. Send the login token as `csrf` in the JSON body for `POST /api/login`, and send `X-CSRF-Token` for chart writes. Submit `_csrf_token` as a form field to `POST /api/logout`.

| Method and path | Behavior |
|---|---|
| `GET /api/patients?q=&after=` | Patient directory, with optional search and cursor |
| `GET /api/patients/{id}?before=` | Demographics and a page of exams for authorized clinicians |
| `POST /api/patients/{id}/exams` | Start a draft; returns `201` with its ID |
| `PUT /api/patients/{id}/exams/{examId}` | Save measurements and notes for the supplied `revision` |
| `POST /api/patients/{id}/exams/{examId}/sign` | Sign an existing saved draft at the supplied `revision` |
| `POST /api/patients/{id}/exams/{examId}/amendments` | Append corrected measurements, notes and a `reason`; returns `201` |

Examination inputs use `odAcuity`, `osAcuity`, `odPressure`, `osPressure`, and `notes`. Acuity is an integer Snellen denominator for numerator 20; pressure is a whole number in mmHg. The validation bounds describe this demo's supported representation, not clinical advice. Save/sign return `204`; validation errors return `422` with `message` and, when applicable, `fields`.

## Local development and checks

Install PHP 8.4+ with `pdo_pgsql`, `mbstring`, and the usual Composer/PHPUnit extensions, Composer 2, Node.js 24 and PostgreSQL 16. Set `DATABASE_URL` to a UTF-8 PostgreSQL database, `APP_SECRET` to a random local secret, and `DEMO_PASSWORD` to a demo password of 12–72 bytes, then run:

```text
composer install
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console app:seed-demo
npm --prefix client ci
npm --prefix client run build
php -S 127.0.0.1:8080 -t public
```

For frontend development, run `npm --prefix client run dev` with the PHP server still running on port `8080`. To run PHPUnit, create a **disposable** database named exactly `ophthalmology_test`, point `DATABASE_URL` at it, and run migrations with `--env=test` first. The suite resets records in that test database only.

```text
php bin/console doctrine:migrations:migrate --env=test --no-interaction
composer test
composer analyse
npm --prefix client run build
```

The GitHub Actions workflow provisions PostgreSQL and runs migration, integration tests, PHPStan and a TypeScript production build.
If the checkout is in a synced folder, set `TEST_RUNTIME_DIR` to a local, unsynced directory to keep temporary test sessions out of the sync service.

## What is not included

No diagnosis, treatment recommendations, file uploads, external EHR integrations, or compliance certification. The audit covers API writes, not clinical data reads. The hosted profile is for synthetic demonstrations only, not for patient care or protected health information.

## Host the synthetic demo on an IPv4 address

Use the [hosted Compose profile](compose.hosted.yaml) on a fresh instance with Docker Compose, a public IPv4 address, and TCP ports `80` and `443` reachable from the internet. This profile serves Symfony through FrankenPHP and Caddy; PostgreSQL is not published. Caddy requests a publicly trusted, short-lived IP certificate from Let's Encrypt and renews it automatically using its persistent `caddy-data` volume. Preserve that volume and keep port `80` open for renewal.

In the checkout, create an untracked `.env.local` with mode `600`: set `PUBLIC_IP`, generate separate random hexadecimal values for `APP_SECRET` and `DB_PASSWORD`, and set `DEMO_PASSWORD` for the synthetic demo accounts. The hosted service runs with `APP_ENV=prod`; only the one-off seed command runs in the development environment to enable the demo fixture command.

```sh
docker compose --env-file .env.local -f compose.hosted.yaml up -d --wait db
docker compose --env-file .env.local -f compose.hosted.yaml build app
docker compose --env-file .env.local -f compose.hosted.yaml run --rm --no-deps app php bin/console doctrine:migrations:migrate --no-interaction
docker compose --env-file .env.local -f compose.hosted.yaml run --rm --no-deps -e APP_ENV=dev app php bin/console app:seed-demo
docker compose --env-file .env.local -f compose.hosted.yaml up -d app
```

Verify the HTTPS URL with a normal browser or `curl` without disabling certificate validation. If issuance is delayed, inspect `docker compose --env-file .env.local -f compose.hosted.yaml logs app` and check that inbound TCP `80` reaches this instance.
