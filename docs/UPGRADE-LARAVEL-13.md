# Upgrading to current Laravel / PHP (point 9)

## Where the app stands
- Framework: Laravel **11.48** (`composer.lock`). Laravel 11's security support ended on 12 March 2026, so the
  app no longer receives framework security fixes.
- Production PHP is 8.4 (dump header: MySQL 8.4). Laravel 13 (released 17 March 2026) requires **PHP 8.3+**, so
  production already meets it. Laravel 12 is supported until 13 Aug 2026 (bugs) / 24 Feb 2027 (security).
- Recommended path: 11 → 12 → 13, running `php artisan test` after each step (bundle 02 is the safety net).

## Important: this was NOT executed in my environment
My sandbox could not reach Packagist, so I could not resolve or install new versions. The bundle contains the plan
and a script; run it on a branch on your machine/CI. Everything else in bundles 01-09 was run on Laravel 11.48
with PHP 8.3 (SQLite) – 100% of the test suite green at each bundle.

## Steps
1. `git checkout -b upgrade/laravel-13`, make sure `php -v` ≥ 8.3 and the suite is green on Laravel 11.
2. Run `bash scripts/upgrade-laravel.sh 12` then `bash scripts/upgrade-laravel.sh 13` (it edits `composer.json`
   constraints with `composer require ... -W`, clears caches, runs the tests and stops on the first failure).
3. Read the official guides for each hop (laravel.com/docs/12.x/upgrade, /13.x/upgrade) and check:
   - `bootstrap/app.php` (already in the Laravel 11+ style, no Kernel/Handler classes remain),
   - CSRF: Laravel 13 formalises `PreventRequestForgery`; the app uses the default web group, nothing custom,
   - first-party packages: `barryvdh/laravel-dompdf`, `maatwebsite/excel`, `laravel/tinker`, `nunomaduro/collision`,
     `phpunit/phpunit` (the tests use PHPUnit attributes, compatible with 11/12),
   - `laravel/breeze` no longer gets updates (the Laravel team moved to new starter kits). The auth code it generated
     lives in `app/` and keeps working; only the `require-dev` package is affected, and it is not needed in production.
4. `composer.json`: `"php": "^8.3"`; CI/servers on PHP 8.4.
5. Deploy: `composer install --no-dev -o`, `php artisan migrate --force`, `php artisan optimize`.

## Smaller hygiene items done in this bundle
- `.env.example`: `APP_DEBUG=false` (the example shipped with debug on).
