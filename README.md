# Fundline

A historical PHP and MySQL application for publishing business proposals and contacting their authors. The repository contains server-rendered pages, account forms, proposal uploads, a user dashboard and an older payment-registration integration.

## Status

This is an earlier project kept as a code sample. The November 2026 maintenance work adds regression tests and fixes specific authentication, proposal-deletion and payment-callback problems. It is not a completed production security review, and the payment and email integrations have not been verified against live providers.

Personal/sample uploaded documents have been removed from the current source. Use synthetic files for local testing.

The complete original database schema is not included. The tests create a small, disposable schema for the paths under test. That fixture is not a replacement for a deployed database backup.

## Code map

| Area | Files |
| --- | --- |
| Registration, login and password reset | `app_logic.php`, `registration.php`, `login.php`, `forgot_password.php`, `new_pass.php` |
| Proposal browsing and dashboard | `home.php`, `posts.php`, `dashboard.php` |
| Proposal deletion | `delete_post.php` |
| Legacy payment verification callback | `status.php`, `includes/payment.php` |
| Password, CSRF and input helpers | `includes/security.php` |
| Database configuration | `includes/db_cons.php` |
| Regression tests | `tests/` |

The project uses PHP, MySQL-compatible SQL, HTML, CSS, Bootstrap and JavaScript. It does not use a PHP framework or a frontend build step.

## Configuration

The maintenance version requires PHP 8.3 or later with `mysqli`, mysqlnd and Argon2id password support. The existing payment code also requires cURL, and email delivery needs a separately configured mail service. Tests use Python 3 and a disposable MySQL-compatible database.

Database credentials now come from environment variables. Set these in the PHP process environment or the hosting control panel, not in a committed file:

```text
FUNDLINE_DB_HOST=127.0.0.1
FUNDLINE_DB_PORT=3306
FUNDLINE_DB_NAME=your_database
FUNDLINE_DB_USER=your_database_user
FUNDLINE_DB_PASSWORD=your_database_password
```

`FUNDLINE_DB_HOST` and `FUNDLINE_DB_PORT` have local defaults. The other three variables are required. The application does not load a `.env` file automatically.

For a local copy with a reviewed original schema and synthetic data, start PHP from the repository root with `php -S 127.0.0.1:8080`. Do not expose the PHP development server to the internet.

## Existing installations: review before updating

1. Back up the existing code and database, then work on a separate test copy.
2. Configure the environment variables above. The old hard-coded connection settings are no longer used.
3. Check `users.password` and apply `migrations/20261129_password_storage.sql` if it cannot store a 255-character value. Review the migration against the actual schema first.
4. Confirm PHP supports Argon2id and that `users` and `password_resets` use InnoDB before using the transactional reset code. The original complete schema and storage engines are not available in this repository.
5. Test an existing account, a new account, reset delivery, payment callbacks and the relevant proposal flows in that separate environment.

Verified legacy MD5 passwords continue to work and are replaced with Argon2id hashes after a successful login. The compatibility path reproduces the old database escaping before checking the legacy hash, including passwords with quotes or backslashes. New and reset passwords use Argon2id directly. A successful reset consumes the account's reset tokens.

Proposal deletion now accepts POST only, checks an authenticated session and CSRF token, validates the ID, and deletes only a post whose stored username belongs to that user ID. The schema uses `posts.username` for ownership; no new ownership column is assumed.

Do not roll code back to the old MD5-only login after accounts have upgraded without a tested authentication recovery plan. Never convert a modern hash back to MD5.

## Running the tests

The database and HTTP tests recreate tables in a database named **`fundline_test`** and refuse another database name. Use a separate local database service and credentials with access only to disposable test data.

```bash
export FUNDLINE_DB_HOST=127.0.0.1
export FUNDLINE_DB_PORT=3306
export FUNDLINE_DB_USER=test_user
export FUNDLINE_DB_PASSWORD=test_password
export FUNDLINE_DB_NAME=fundline_test

php tests/security_unit.php
python3 tests/http_security_test.py
```

Set `PHP_BINARY` if PHP is not available as `php`. The HTTP test starts and stops its own local PHP server and runs the database checks first.

Coverage includes modern and legacy password verification, long passwords, legacy-hash upgrade, inactive accounts, reset-token reuse, request methods, missing sessions, CSRF rejection, invalid IDs, cross-account deletion and mocked payment verification. The test database and payment responses contain synthetic values only. No test contacts a payment provider. The workflow in `.github/workflows/php-checks.yml` runs syntax checks and these regressions; it does not deploy the app.

## Payment callback scope

`status.php` now requires `FUNDLINE_PAYMENT_SECRET` in the server environment and fails closed if it is missing. The previous tracked secret literal has been removed from the current source. A previously published key must be revoked or replaced at the provider if it belonged to a real account; removing it from the current file does not remove Git history.

The callback keeps TLS certificate and hostname verification enabled, binds transaction references as SQL values, and checks the provider result, successful transaction status, charge code, reference, NGN currency and the exact expected amount stored on the account. It activates only the matching pending account. Failed, malformed or unavailable responses leave the account unchanged, and a repeated verified callback does not create another activation.

These checks follow the [legacy Rave v2 verification contract](https://developer.flutterwave.com/v2.0/reference/xrequery-transaction-verification), reviewed on 29 November 2026. Mock-response tests cover mismatched fields, provider failure, repeated callbacks and an amount changed while verification is in progress. The live provider transport, merchant configuration and registration checkout have not been exercised.

Before using payments, review the provider's current endpoint support, replace any exposed credentials, configure the registration public key and callback URL, confirm that each stored reference is unique and each expected amount is set server-side, test account-status transitions in the provider's sandbox, and define reconciliation, retry/rate-limit and webhook handling. This maintenance work does not certify the old payment integration for live use.

## Remaining work

The upload, proposal-editing, registration checkout, mail and other form paths need a separate review before any deployment. Reset-token expiry, login throttling, output escaping, mail configuration, dependency updates and a complete schema are also outstanding. Passing these focused tests does not establish that the whole application is safe for production use.

See [CONTRIBUTING.md](CONTRIBUTING.md) for the scope and review process for changes.
