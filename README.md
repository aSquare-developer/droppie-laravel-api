# Droppie Track

Droppie Track is a Laravel application for tracking driving routes. Users select validated Google addresses, and route distances are calculated asynchronously with Google Routes API.

Test application: [https://droppie.asquare.ee/](https://droppie.asquare.ee/)

## Features

- Laravel Sanctum authentication
- Google OAuth sign-in
- Google Places address autocomplete and validation
- Optional Google Address Validation API verification
- Asynchronous route distance calculation by car, scooter or bicycle, or on foot
- Reusable normalized address records
- Route filtering, profile management, and PDF reports
- In-app support messages between users and staff, with email notifications

## Requirements

- PHP 8.3+
- Composer
- Node.js 20.19+ or 22.12+ and npm (Vite 8)
- MariaDB 11.4 (production) or MySQL 8+, utf8mb4
- Google Cloud project with billing enabled

Enable these Google Cloud APIs:

- Routes API
- Places API / Places API (Legacy)
- Address Validation API, if postal validation is enabled

## Installation

```bash
git clone https://github.com/aSquare-developer/droppie-laravel-api.git
cd droppie-laravel-api

composer install
npm install

cp .env.example .env
php artisan key:generate
```

Configure the database and Google API credentials in `.env`:

```env
DB_CONNECTION=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=droppie_track
DB_USERNAME=root
DB_PASSWORD=

GOOGLE_MAPS_API_KEY=your-google-api-key
GOOGLE_CLIENT_ID=your-google-oauth-client-id
GOOGLE_CLIENT_SECRET=your-google-oauth-client-secret
GOOGLE_REDIRECT_URI=/auth/google/callback
GOOGLE_ROUTES_API_KEY="${GOOGLE_MAPS_API_KEY}"
GOOGLE_PLACES_API_KEY="${GOOGLE_MAPS_API_KEY}"
GOOGLE_ADDRESS_VALIDATION_API_KEY="${GOOGLE_MAPS_API_KEY}"
GOOGLE_ADDRESS_VALIDATION_ENABLED=false
GOOGLE_MAPS_LANGUAGE=en
GOOGLE_PLACES_COUNTRY=FI,EE
```

On MySQL use `DB_CONNECTION=mysql`; both connections read the same `DB_*` settings.

Then run:

```bash
php artisan migrate
composer dev
```

`composer dev` runs `php artisan dev`, which starts the Laravel server, queue listener, logs, and Vite (`php artisan dev:list` shows them).

## Google OAuth

Create a Web application OAuth client in Google Cloud Console. Add the full callback URL to its authorized redirect URIs, for example:

```text
https://droppie.example.com/auth/google/callback
```

Set `GOOGLE_CLIENT_ID` and `GOOGLE_CLIENT_SECRET` in the application environment. The relative `GOOGLE_REDIRECT_URI` uses `APP_URL`, so production must have the correct public HTTPS URL configured.

## Address Validation

Routes accept Google `place_id` values instead of free-form address strings. A valid address must include a postal code, city, country, street, house number, and coordinates.

Addresses are stored in the reusable `addresses` table. The `routes` table stores only `start_address_id` and `end_address_id`.

The address catalog is shared only for `place_id` deduplication. Autocomplete history is stored in `address_usages` and scoped to the authenticated user, so one user cannot receive addresses previously entered by another user.

The profile has a country (ISO code, chosen from a list) and a home city. When the city is saved, its coordinates are looked up with Places "Find Place" (same Places API key). The lookup runs again when the city or country changes, or when an earlier lookup failed and left the coordinates empty; an unchanged city with coordinates sends no request. If the city cannot be found, the profile is saved without the city bias.

Suggestions from Google prefer the profile country (`region`) and places within 50 km of the city (`location`/`radius`); `GOOGLE_PLACES_COUNTRY` still restricts them to its countries. Those parameters only rank results, so the request also sends the city as `origin`, which makes Google return each match's distance. When at least one match is within 50 km, the ones farther away are dropped; when none is, all matches are shown, so typing another city's name still finds addresses there (no `strictbounds`). This filter runs before the history is merged in, so a nearby Google match that repeats a "Recent" entry still counts as near.

Autocomplete lists the user's matching history first (marked "Recent") and asks Google Places only when the history has fewer than five matches; Google results already in the history are skipped. If Google is unavailable, the history matches are still returned.

## Terms of Use, Privacy Policy and Google Maps Attribution

`/terms` and `/privacy` are public pages (guests, signed-in and unverified users). Their links are in the footer of every page, and the sign-in and registration pages say that creating an account (with the form or with Google) means agreeing to them.

The operator's details come only from the environment (`config/legal.php`):

```env
LEGAL_OPERATOR_NAME="Company name OÜ"      # required
LEGAL_REGISTRY_CODE=                       # optional, line left out when empty
LEGAL_ADDRESS=                             # optional, line left out when empty
LEGAL_CONTACT_EMAIL=privacy@example.com    # required, a valid address
LEGAL_EFFECTIVE_DATE=2027-01-15            # required, YYYY-MM-DD
```

In production both pages answer 404 and the links are hidden until the three required values are set and valid, so an unfinished text is never published. Locally and in tests the pages always open and show which variable is missing. Run `php artisan config:cache` after changing them.

Addresses and distances from Google are shown without a Google map, so they carry the official Google Maps logo (`public/images/google-maps/`, files used unchanged) through the `<x-google-maps-attribution />` component: grey on light backgrounds, white on dark ones, for the chosen theme or the system theme. It is shown in the address suggestions, on the trip list, on the edit form, in the report history, on the admin page's address list and in the PDF report.

## Travel Modes

The profile has a travel mode: **Car** (default), **Scooter or bicycle**, or **On foot**. New routes are calculated by Google Routes for that mode (`DRIVE`, `BICYCLE`, `WALK`; scooters ride where bicycles do), and every route keeps the mode it was created with, so changing the profile never changes old trips. An edited route is recalculated in its own mode. Distances are cached per mode.

PDF reports list every trip. Car trips have odometer readings and move the vehicle mileage; other trips show "–" and their mode under the addresses, and the summary adds the car kilometres when both kinds are in the period. The vehicle registration number and mileage are only required when the period has car trips.

The API returns `travel_mode` (`drive`, `bicycle`, `walk`) on the user (`GET /api/me`, `PATCH /api/profile` accepts it) and on routes.

## Trip Reports and Mileage

The vehicle mileage in the profile is the start reading of the next trip report. Generating a report moves it to the report's end reading. To avoid counting trips twice, a new report must start after the latest report of the vehicle; overlapping or earlier periods are rejected. Requesting the same period again downloads the stored report.

Only the latest report can be deleted. Its start reading goes back to the profile mileage (unless the mileage was changed by hand since), so the period can be generated again.

## Queue and Scheduler

Route distance calculation runs through the Laravel queue on the `database` connection (`QUEUE_CONNECTION=database`); no Redis is needed. Temporary Google Routes failures are retried by the queue (3 tries, 15 s and 60 s apart) with one HTTP attempt per try (`GOOGLE_ROUTES_MAX_ATTEMPTS=1`), so a route costs at most three Google requests during an outage.

Locally, `composer dev` runs a queue listener, or run one by hand:

```bash
php artisan queue:work
```

The Laravel scheduler (`routes/console.php`) runs these tasks:

- `queue:work --stop-when-empty --max-time=50` every minute: processes the queued jobs and exits, so no long-running worker or process manager is needed.
- `routes:recover-stuck` every ten minutes: marks routes stuck in `pending` or `processing` for 60 minutes as failed (`--minutes` changes this), so they can be edited or deleted again.
- `sanctum:prune-expired --hours=24` daily at 03:17: deletes API tokens that expired more than a day ago.
- `queue:prune-failed --hours=720` daily at 03:27: deletes failed jobs older than 30 days.
- `cache:prune-expired` daily at 03:37: deletes expired rows from the `cache` and `cache_locks` tables. The database cache only removes an expired key when it is read again, so without this the table only grows.

Check them with `php artisan schedule:list`.

### Failure alerts

Set `ADMIN_ALERT_EMAIL` to get an email when background work fails:

- a queued job has used up its retries (for example Google Routes stayed unavailable);
- Google rejects the route request or the Routes API key is missing, which needs the administrator rather than the user.

"No drivable route between the chosen addresses" is not alerted: it is shown on the route itself. At most one email is sent per kind of failure every `ADMIN_ALERT_THROTTLE_MINUTES` (default 15); the next email says how many similar failures happened in between. Emails go through the configured mailer, so with `MAIL_MAILER=log` they are written to the log until real mail is set up. A failing mailer never stops the queue worker.

### Production

No Supervisor, systemd or other process manager is needed. A single cron entry runs the scheduler every minute:

```bash
* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1
```

The cron entry must run every minute and call the PHP CLI binary (on some shared hosts plain `php` in cron is not the CLI version, so use its full path). The scheduler then starts `queue:work` and `routes:recover-stuck` itself. Remove any separate cron job that runs `queue:work` directly. Deploys run `php artisan queue:restart`, so a worker still running old code exits after its current job.

## Error Monitoring (Sentry)

Errors, failed background jobs and the scheduler are reported to Sentry (project `droppie`, EU region) through `sentry/sentry-laravel`. Without a DSN the SDK sends nothing, so it stays off locally, in CI and in tests.

Set these in the server's `.env`, then run `php artisan config:cache`:

```env
SENTRY_LARAVEL_DSN=https://...@....ingest.de.sentry.io/...   # Sentry → Project settings → Client Keys (DSN)
SENTRY_TRACES_SAMPLE_RATE=0.1                                 # optional, share of requests traced
```

Check the setup on the server:

```bash
php artisan sentry:test
```

The event shows up in Sentry within a minute.

- **Environment** is `APP_ENV`.
- **Release** is the short git SHA. The deploy writes it to a `REVISION` file next to the code, so there is nothing to set by hand; `SENTRY_RELEASE` overrides it.
- **Background jobs** are reported once they have used up their retries, not on every attempt. A rejected Google request or a missing Routes key is reported right away. "No drivable route" is a normal state of a route and is not an error. The failure emails to `ADMIN_ALERT_EMAIL` keep working alongside Sentry.
- **Scheduler**: `queue:work`, `routes:recover-stuck`, `sanctum:prune-expired` and `queue:prune-failed` send Sentry Cron check-ins. These housekeeping commands are not traced (`ignore_transactions`), since a trace every minute used up most of the span quota; the jobs they run and web requests still are. A monitor reports missed runs, so you notice if the server's cron stops. `queue:work` opens an issue only after three missed minutes in a row.
- **Privacy**: no personal data is sent automatically (`send_default_pii` is off), and request bodies are never attached. `App\Support\SentryScrubber` also removes passwords, Sanctum tokens, Google API keys, cookies and SQL values from events, traces and breadcrumbs. The user is identified by id only.

## Roles and Admin Page

Every account has one of three fixed roles: `user` (default), `moderator` or `admin`. Admins can do everything moderators can. The `moderate` gate (moderators and admins) opens the support messages section.

Roles can only be changed on the server; registration, Google sign-in and profile updates never touch them:

```bash
php artisan users:set-role mari@example.com admin
php artisan users:set-role mari@example.com user
```

The command refuses to take the admin role from the last admin, so make another user admin first. `GET /api/me` shows the role read-only.

Admins see an **Admin** link in the top menu; moderators and admins also see **Messages** (see Support Messages). `/admin` and `/admin/users` answer 404 to everyone else, guests included. The overview shows aggregate figures, cached for 5 minutes:

- users: total, new, active (by `last_active_at`, updated at most every 5 minutes per user), per role, signed in with Google, and the emails of admins and moderators;
- routes by period and distance status; stored addresses and the 10 most used ones (address and count only);
- PDF reports, cached route distances, queue and failed jobs;
- Google API requests per service today and this month from `api_usage_daily`, the distance cache hit rate, and a warning above 8 000 Routes requests a month (the free Compute Routes Essentials tier is 10 000).

**Users** (`/admin/users`, linked from the overview) lists the registered accounts, 25 per page:
- name, email (with a "not verified" mark), role, and sign-in method (Google or password);
- registration date and last activity (Tallinn time; `last_active_at` is updated at most every 5 minutes, "Never" for accounts that were not active since tracking started);
- the number of routes.

The list is sorted by last activity (default) or by registration date, and can be searched by email, first name or last name.

Every real request to Google Routes, Places (Autocomplete, Details, Find Place) and Address Validation is counted per day; distance cache hits are counted as `routes_cache_hit`. A failed count is only logged and never breaks the request.

## Support Messages

Users ask questions inside Droppie (**Support** in the top menu), and moderators and admins answer them in **Messages** (`/admin/messages`). Each conversation is a thread with a subject and plain-text messages. There are no attachments, HTML or markdown. Text is escaped when shown, and line breaks are kept.

**Who sees what**

- **Users** see only their own threads. Another user's thread answers 404 on the web and in the API.
- **Staff replies, as users see them:** every staff reply is signed with the fixed "Droppie support". Pages, API responses and emails to users never contain a staff member's name, email, id or role. The API resources list their fields one by one.
- **Staff** (the `moderate` gate: moderators and admins) see every thread, the author's name and email, and which staff member wrote each reply. These are shown only in the staff section. `/admin/messages` answers 404 to everyone else, guests included.
- **`/admin` and `/admin/users`** stay admin-only, so moderators get 404 there.
- **Verified email:** writing to support needs one, like every other page. Before that, the web redirects to the verification page and the API answers 403.

**Statuses**

| Status | When | Users see |
|---|---|---|
| `open` | new, or the user wrote after the last reply | "Waiting for support" (staff: "Awaiting reply") |
| `answered` | staff replied last | "Answered" |
| `closed` | staff pressed **Close** | "Closed" |

- **Writing in a closed thread:** nobody can. A user who needs more help starts a new thread. Staff press **Reopen** first; the thread goes back to `answered` or `open`, depending on who wrote last.
- **Saving a message:** the new message, the status and `last_message_at` change in one transaction with the thread row locked. Two staff members replying at once both get their message saved.
- **Unread markers:** a user's list shows "new reply" when support wrote after the user last opened the thread. The staff list marks threads the user wrote in after staff last opened them.
- **Menu counter:** the **Messages** menu item shows how many threads await a reply.
- **Admin page:** `/admin` shows how many conversations are open and how many days the oldest one has been waiting for a reply.

**Limits**

- at most 5 open (not closed) threads per user;
- at most 3 new threads an hour per user (`support-thread` rate limiter);
- at most 10 messages an hour per user (`support-message`);
- subject up to 120 characters, message up to 5 000;
- staff replies are not rate-limited.

**Emails**

| Event | Who gets it | Content |
|---|---|---|
| A user asks a question or writes in a thread | every admin and moderator from the `users` table (not `ADMIN_ALERT_EMAIL`), except the author | thread subject, author's name, link to `/admin/messages/{id}` |
| Staff reply | the thread's user, if their email is verified | "You have a new reply from Droppie support", thread subject, link to `/support/{id}` |

- **Never in emails:** message text, or any staff name or address. Emails come from `MAIL_FROM_ADDRESS` with no Reply-To.
- **Throttling:** at most one email per recipient and thread every 15 minutes. The next email says how many messages arrived in between. No email goes to the author of the message.
- **Queue:** emails are queued, so the scheduler's `queue:work` sends them within about a minute (see Queue and Scheduler). If an email cannot be queued, the message is still saved, the user sees no error, and the failure is logged with the thread id only. An email that fails in the queue is retried, and then reported like any failed job.
- **Settings:** only the usual `MAIL_*` settings are needed (see Mail). There are no subscription settings.

**Privacy**

- **Logs:** message text and subjects are never logged.
- **Sentry:** `SentryScrubber` filters any `subject` or `body` field, and request bodies are never sent.
- **Deleting accounts:** deleting a user deletes their threads and messages. Deleting a staff account keeps its replies; the sender just becomes empty, and the replies still show as "Droppie support".

**API** (`auth:sanctum` + verified email, the user's side only)

| Method | Endpoint | Body | Response |
|---|---|---|---|
| `GET` | `/api/support/threads` | | the user's threads, 25 per page, newest activity first |
| `POST` | `/api/support/threads` | `subject`, `body` | 201, the thread with its messages |
| `GET` | `/api/support/threads/{id}` | | the thread with its messages; marks it read |
| `POST` | `/api/support/threads/{id}/messages` | `body` | 201, the thread with its messages; 403 if the thread is closed |

- **Thread fields:** `id`, `subject`, `status`, `status_label`, `can_reply`, `has_new_reply`, `last_message_at`, `created_at`, `messages`.
- **Message fields:** `id`, `from_support`, `author` ("You" or "Droppie support"), `body`, `created_at`.

## PDF Reports

Trip reports are rendered with [Fagus](https://github.com/nforst/fagus), from the Blade view `resources/views/pdf/routes-report.blade.php`. Page size, margins and the "Page N of M" footer come from its `@page` rules, and the table header repeats on every page.

Fagus is a native binary, not PHP. Its Composer plugin downloads the binary for the machine that runs `composer install` (allowed in `composer.json`, with `install-strict` so a missing binary fails the install), and PHP starts it with `proc_open`.

- **Local:** `composer install` sets it up on macOS and Linux.
- **Production:** the release is built on GitHub Actions (Linux x86_64) and ships the binary in `vendor/`, so the server needs `proc_open` enabled and must allow running a binary from the app directory.

Check it with:

```bash
php artisan pdf:check
```

The deploy runs this before switching releases, so a server that cannot run the binary keeps the previous release.

## Security Headers and Logs

Every response carries:
- `X-Content-Type-Options: nosniff`;
- `X-Frame-Options: DENY` and `Content-Security-Policy: frame-ancestors 'none'`, so the site cannot be framed (clickjacking);
- `Referrer-Policy: strict-origin-when-cross-origin`;
- a `Permissions-Policy` that turns off camera, microphone, geolocation and payment.

In production over HTTPS it also sends `Strict-Transport-Security` (one year). In production the session cookie is HTTPS-only unless `SESSION_SECURE_COOKIE=false` is set explicitly.

Recommended log settings in the production `.env`; errors are reported to Sentry as well:

```env
LOG_STACK=daily
LOG_DAILY_DAYS=14
LOG_LEVEL=warning
```

Then run `php artisan config:cache`. Daily files are named `laravel-YYYY-MM-DD.log` in `storage/logs`, and files older than 14 days are deleted automatically.

## Mail

Locally `MAIL_MAILER=log` writes every email to the log. Production sends over SMTP with a mailbox on the project's own domain, so that SPF and DKIM pass and the email does not land in spam.

1. **Create a mailbox** for the sender, for example `noreply@asquare.ee`, in the hosting control panel. Take the outgoing (SMTP) server, port and encryption from that mailbox's settings page.
2. **Set the mailer** in the production `.env`, then run `php artisan config:cache`:

   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=<SMTP server from the mailbox settings>
   MAIL_PORT=465                 # 465 = SSL/TLS, 587 = STARTTLS; leave MAIL_SCHEME empty
   MAIL_USERNAME=noreply@asquare.ee
   MAIL_PASSWORD=<mailbox password>
   MAIL_FROM_ADDRESS=noreply@asquare.ee
   MAIL_FROM_NAME=Droppie
   ```

   `MAIL_FROM_ADDRESS` must belong to the same domain as the mailbox; otherwise the server may refuse it, or receivers may mark it as spam.
3. **Check the domain's DNS** in the control panel:
   - **SPF:** one TXT record that includes the mail server;
   - **DKIM:** turned on for the domain;
   - **DMARC:** a TXT record at `_dmarc`, `v=DMARC1; p=none; rua=mailto:…` to start with.
4. **Send a test email** from the server, to an address outside the domain (Gmail works well for this):

   ```bash
   php artisan mail:test you@gmail.com
   ```

   The command shows the mailer, sender and recipient, and the server's error message if sending fails. In Gmail, "Show original" should read `SPF: PASS`, `DKIM: PASS` and `DMARC: PASS`.

With mail working, the failure alerts to `ADMIN_ALERT_EMAIL` are delivered instead of logged, and password reset and email verification work.

## Passwords

Web and API registration share one policy (`Password::defaults()` in `AppServiceProvider`): at least 10 characters with letters and numbers. In production new passwords are also checked against Have I Been Pwned (only a hash prefix is sent; if the service is unreachable the check passes), so the server needs outbound HTTPS to `api.pwnedpasswords.com`. Existing passwords keep working.

## Password Reset

"Forgot password?" on the login page (`/forgot-password`) emails a link to `/reset-password/{token}`. The link is valid for 60 minutes and works once. The answer is the same whether or not the email is registered, so the form does not reveal who has an account.

A successful reset:
- sets the new password and marks the email as verified, since the link proves the owner;
- deletes every API token and every web session of the account, so the user is signed out on all devices.

The API offers the same flow for the mobile client:

```text
POST /api/forgot-password   {email}
POST /api/reset-password    {token, email, password, password_confirmation}
```

Rate limits:
- reset links: 3 per minute per email and IP, and 20 per hour per IP;
- saving the new password: 10 attempts per minute per IP.

It needs working mail; see [Mail](#mail).

## Email Verification

After registration (web or API) Droppie emails a link to `/email/verify/{id}/{hash}`. The link is signed, valid for 60 minutes, and works without signing in, so it can be opened on any device. It stops working if the account's email changes.

Until the email is verified, the user can only:
- on the web: see the "Verify your email" page (`/email/verify`), ask for a new link, sign out. Every other page redirects there;
- through the API: `GET /api/me` (`user.email_verified_at` is `null`), `POST /api/email/verification-notification` for a new link, `POST /api/logout` and `/api/logout-all`. Every other endpoint answers `403 {"message": "Your email address is not verified."}`.

`POST /api/register` still returns a token, plus `verification_email_sent` (false when the mail server failed; registration is not undone, the user asks for a new link). New links are limited to 2 per minute and 10 per hour per account.

These also count as a verified email: signing in with Google (Google has verified it), and a password reset (the reset link proves the mailbox). So if someone registered with another person's address, the real owner takes the account over with "Forgot password?", which also signs the other person out everywhere.

Accounts created before verification existed are not marked verified: on their next sign-in they get the same page and confirm their address once.

## Database Backups

`php artisan db:backup` runs every night at 02:47, with a Sentry Cron check-in like the other scheduled tasks. It writes a consistent dump of the whole database (one transaction, the app keeps running) to `storage/app/private/backups/droppie-YYYY-MM-DD-HHMMSS.sql.gz`:
- outside the web root, readable only by the hosting account (`0600`);
- on the server `storage/` is shared between releases, so backups survive deploys and rollbacks;
- backups older than `BACKUP_KEEP_DAYS` (default 14) are deleted, but only after a new backup succeeded;
- the password goes to `mariadb-dump` through a temporary option file, never on the command line;
- a failed or cut-off dump leaves no file, fails the Cron check-in and emails `ADMIN_ALERT_EMAIL`.

It uses `mariadb-dump` (or `mysqldump`) from the `PATH`; set `BACKUP_DUMP_BINARY` / `BACKUP_CLIENT_BINARY` if the tools live elsewhere. `BACKUP_PATH` moves the backups.

These backups are on the same server as the database. They protect against mistakes and broken migrations, not against losing the server. For that the host's own backups count:

- **Zone.ee** backs up the production database every day (the run starts about 02:10 UTC and ends between 02:50 and 05:30 UTC) and keeps each backup for **14 days**. Both are shown, and the retention can be changed, in the Zone control panel under the database's backups ("Varukoopiad"); a backup is restored from there too.
- Checked on 2026-12-12: the daily Zone runs all finished with `success`, and a `db:backup` file was restored with `db:restore-test` into a separate database, all 18 tables and row counts matching.

Copy a backup off the server from time to time as well:

```bash
scp <user>@<server>:<app-path>-releases/shared/storage/app/private/backups/droppie-<date>.sql.gz .
```

### Testing a restore

Create a second, empty database (for example `<db>_restore`) in the hosting panel, then on the server (delete that database afterwards, or rerun with `--fresh`: it holds a full copy of the user data):

```bash
cd <app-path>
php artisan db:backup                                         # a fresh backup, or use an existing one
php artisan db:restore-test --database=<db>_restore           # newest backup
php artisan db:restore-test droppie-<date>.sql.gz --database=<db>_restore --username=<db>_restore --fresh
```

The command loads the backup into that database and prints every table with its row count in the live database and in the restored copy; rows added after the backup show up as differences, a missing table fails the test. It refuses the live database, and a database that already has tables unless `--fresh` is given. `--username` is for a database with its own user (the password is asked). It only reads the live database.

### Restoring after data loss

1. Put the site into maintenance mode: `php artisan down`.
2. Keep the current state first: `php artisan db:backup`.
3. Load the chosen backup into the live database (this replaces its tables):

   ```bash
   gunzip -c storage/app/private/backups/droppie-<date>.sql.gz | mariadb -h <host> -u <user> -p <database>
   ```

4. `php artisan migrate --force` (only needed if the backup is older than the current release), then `php artisan up`.

## API Tokens

Sanctum API tokens expire after `SANCTUM_TOKEN_EXPIRATION` minutes (default 30 days). Clients must log in again once a token has expired.

## Tests

```bash
vendor/bin/pest
vendor/bin/pint --test
npm run build
```

Tests run on MySQL/MariaDB, like production; CI uses MariaDB 11.4, the production version. Create an empty test database once (the defaults are in `phpunit.xml`; real environment variables override them):

```sql
CREATE DATABASE droppie_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'droppie'@'127.0.0.1' IDENTIFIED BY 'secret';
GRANT ALL ON droppie_test.* TO 'droppie'@'127.0.0.1';
```

The test suite wipes this database on every run, so never point it at a database with real data.

### Browser tests

The dashboard JavaScript (`resources/js/app.js`) is tested in Chromium with Playwright (`tests/Browser`):
- a queued route finishing updates its card, the totals and Edit/Delete without a reload, and what is typed in the route form stays;
- address autocomplete shows suggestions and marks the chosen address valid, and the form is not sent without chosen addresses;
- the theme toggle cycles Auto → Light → Dark and is remembered;
- deleting a route asks for confirmation.

```bash
npm ci
npx playwright install chromium   # once
npm run build
npm run test:browser
```

The tests start PHP's built-in server on port 8011 against the same `droppie_test` database (`DB_*` variables override it) and reset it with `Database\Seeders\BrowserTestSeeder` before each test, so don't run them at the same time as Pest. No queue worker runs, so a seeded route stays queued until the test finishes it. Google is faked at the app's own `/addresses/*` endpoints. CI runs them as the separate "Browser tests" job and keeps the Playwright report of a failed run for 7 days.

## Production Deployment

Pushes to `main` run tests, build a production release, and deploy it through `.github/workflows/deploy-production.yml`.

Create a GitHub Environment named `production` and add these secrets:

- `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_PATH`
- `DEPLOY_SSH_KEY`, `DEPLOY_KNOWN_HOSTS`
- `DEPLOY_PORT` (optional, defaults to `22`)
- `PRODUCTION_URL` (optional health check URL)

Use a dedicated SSH key without a passphrase. Store the complete multiline private key, including its `BEGIN` and `END` lines, in `DEPLOY_SSH_KEY`, and add its public key to the deploy user's `~/.ssh/authorized_keys`. Set `DEPLOY_KNOWN_HOSTS` to the output of `ssh-keyscan -p your-port -H your-server`. The host and port must exactly match `DEPLOY_HOST` and `DEPLOY_PORT`.

Verify the key before deploying with `ssh -i ~/.ssh/droppie_deploy -o IdentitiesOnly=yes -p your-port your-user@your-server true`.

The server must have PHP 8.3+, `tar`, a configured `.env`, and the scheduler cron job described in [Queue and Scheduler](#queue-and-scheduler). The web server must follow symlinks (Apache's default `SymLinksIfOwnerMatch` is enough, since one user owns everything).

### Releases and rollback

`DEPLOY_PATH` is a symlink to the live release. The document root (`DEPLOY_PATH/public`) and the cron command (`cd DEPLOY_PATH && php artisan schedule:run`) never change. Releases and shared files live next to it:

```text
<DEPLOY_PATH>-releases/
├── releases/<UTC time>-<short sha>/   one per deploy, the newest 5 are kept
└── shared/
    ├── .env                           linked into every release
    ├── storage/
    └── well-known/                    public/.well-known (certificate challenges)
```

A deploy (`deploy/release.sh`) runs these steps:

1. Unpack the release and link the shared files.
2. Run `migrate` and `optimize` in the new release while the old one keeps serving.
3. Copy the previous release's hashed assets (`public/build/assets`) into the new one, so pages rendered by the old code still find their CSS and JS.
4. Switch the symlink atomically.
5. Run `queue:restart`.
6. Clear PHP's OPcache (`deploy/reset-opcache.sh`, also run after a rollback).
7. Check `/up`, then the frontend (`deploy/smoke-check.sh`, also run after a rollback). The check reads the CSS and JS file names from the live release's `public/build/manifest.json`, requires `/login` to reference exactly those files, and requires each file to answer 200 as `text/css` or JavaScript. This catches PHP still serving an older release, or missing build files.

If any step before the switch fails, the new release is deleted and the old one stays live. Maintenance mode is used only when there are pending migrations, and only while they run. If `/up` or the frontend check fails after the switch, the workflow switches back to the previous release by itself and clears OPcache again. To run the check by hand:

```bash
bash ~/.droppie-deploy/smoke-check.sh /path/to/DEPLOY_PATH https://your-site
```

It prints which files the release expects, and, on failure, which files `/login` actually references.

To roll back by hand, run the **Deploy production** workflow (Actions → Run workflow) with `action: rollback`. Leave `release` empty for the release before the current one, or name a directory from `releases/`. The same works on the server:

```bash
bash ~/.droppie-deploy/rollback.sh /path/to/DEPLOY_PATH            # previous release
bash ~/.droppie-deploy/rollback.sh /path/to/DEPLOY_PATH <release>  # a specific one
```

Database migrations are not rolled back, so keep migrations backward compatible (add first, remove in a later release).

After a switch, PHP may keep serving the previous release. OPcache keys `public/index.php` by its symlinked path, while `__DIR__` inside the compiled file is the resolved release directory. A PHP worker that recompiles the file while its realpath cache still points at the old release (`realpath_cache_ttl`, 120 s on the host) keeps the old directory until PHP restarts.

`deploy/reset-opcache.sh` fixes this. It waits for the realpath caches to expire, then calls `opcache_reset()` from a one-off, randomly named file in `public/` and deletes that file. This adds about two minutes to every deploy and rollback. To clear the cache by hand:

```bash
bash ~/.droppie-deploy/reset-opcache.sh /path/to/DEPLOY_PATH https://your-site 0
```

The first deploy converts an existing plain `DEPLOY_PATH` directory into this layout by itself. It copies `.env`, `storage` and `public/.well-known` into `shared/` and keeps the old directory as `releases/00000000000000-legacy`, so it is also the rollback target if that first release fails its health check.

