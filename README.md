# Daily Micro-Challenge Arena

A lightweight daily puzzle platform built with HTML5, vanilla JavaScript, Tailwind CSS, PHP 8.2+, and MySQL 8.0+.

## Requirements

- PHP 8.2 or newer
- MySQL 8.0 or newer
- Apache/XAMPP or another PHP-compatible server
- Composer
- Node.js and npm for Tailwind builds

Optional:

- Judge0-compatible code sandbox
- SMTP provider (required for email/password registration, verification, and password recovery)

## Setup

1. Copy `.env.example` to `.env` and set the database credentials.
   The application requires a readable `.env` outside local development and validates
   the database settings before connecting. Keep `.env` out of source archives.
2. Import the schema:

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/schema.sql"
   ```

3. Import the Phase 2, Phase 4, workflow, notification, integrity, and account/social
   hardening migrations in order:

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/002_phase2.sql"
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/003_phase4.sql"
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/004_account_practice_moderation.sql"
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/005_notification_dedupe.sql"
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/006_integrity_elo_audit.sql"
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/migrations/007_account_social_hardening.sql"
   ```

4. Optionally import seed challenges and badges:

   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "source C:/xampp/htdocs/DailyMicroChallenge/database/seeds.sql"
   ```

5. Install dependencies:

   ```powershell
   composer install
   npm install
   npm run assets:build
   ```

6. Point Apache DocumentRoot at `public/`.
7. Open `/auth.php`, create an account or use guest mode, and open `/play.php`.
   New password accounts must verify their email before signing in. Configure
   `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `SMTP_ENCRYPTION`,
   `SMTP_FROM_EMAIL`, and `SMTP_FROM_NAME` in `.env` for verification and password
   recovery messages. Existing non-guest accounts are grandfathered as verified by
   migration 004.
   For code challenges, set `JUDGE0_URL`; use `JUDGE0_AUTH_TOKEN` for a self-hosted
   Judge0 instance, or `JUDGE0_API_KEY` and `JUDGE0_RAPIDAPI_HOST` for RapidAPI.

## Social, practice, and moderation

- Leaderboards use paginated SQL rankings and a 15-second file cache that is cleared
  after ranked submissions. Frontend assets are self-hosted; rendered pages send a
  nonce-based Content Security Policy.
- `/notifications.php` displays and marks notifications read. `/social.php` supports
  friend requests, acceptance/removal/blocking, league standings, member departure,
  and owner-only invite-code rotation. A league owner leaving dissolves that league.
- `/archive.php` opens separate, unranked practice attempts. They do not affect points,
  streaks, Elo, or daily submissions.
- Daily submissions and challenge comments can be reported. Users can remove their own
  comments; admins can review reports and remove reported comments, clear
  suspicious-submission flags, ban/unban users, and edit/deactivate challenges from
  `/admin/`. Challenge changes are audited and locked after attempts begin.
- Subsecond correct solves and repeated unusually fast correct solves are flagged for
  moderator review. Timing is a risk signal, not proof of cheating.
- Promote a verified account to administrator from the server CLI only:

  ```powershell
  php bin/promote_admin.php admin@example.com
  ```

- The optional demo seed login is `demo@example.com` with password `ArenaDemo2026!`.
  Do not import development seeds into a production database.

- `/forgot_password.php` and the verification/resend forms use one-time, expiring
  tokens; tokens are stored as hashes.

## Scheduled rollover

On Linux, schedule:

```cron
0 0 * * * cd /var/www/daily-challenge-arena && php cron/daily_rollover.php >> storage/logs/rollover.log 2>&1
```

## Testing

```powershell
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml
```

## Health check

`GET /api/health.php` reports PHP, cURL, PDO MySQL, and database connectivity.

## Abuse limits and privacy

Guest creation, registration, sign-in, comments, reports, and practice/code runs are
rate-limited using hashed client identities in `rate_limits`. Leaderboards cache
shared public pages for 15 seconds; polling pauses while a tab is hidden. The daily
rollover removes expired rate-limit entries and notification history older than 90
days, unverified password accounts older than 7 days, and inactive guests older than
180 days. Public leaderboards exclude friends-only/private profiles; accepted friends
can see friends-only results around their rank and in league standings.
