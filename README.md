# ML Doctors CRM — Laravel 13

This is a working Laravel application built from the workflows and branding in the supplied static ML Doctors preview. It includes PHP controllers, Eloquent models, migrations, server-rendered Blade forms, private uploads and automated tests. Laravel is locked to 13.45.0 in `composer.lock`.

The interface is rebuilt as responsive server-rendered screens. It is not a pixel-for-pixel conversion of the original preview. Records are stored in a database, not in browser localStorage. No real patient data or original database was supplied or imported.

## Included workflows

- Real session login, logout, throttled login attempts, hashed passwords and CSRF-protected forms.
- Administrator, staff and client roles. New accounts require administrator approval. Staff receive section permissions; those permissions cover all records in that section. Workflow sections linked to a case also require Medical cases access.
- Medical cases / new instructions: create, edit, search, status filters, dates, contacts, notes and archive status.
- Expert assignments, appointments, report tracking, diagnostics, rehabilitation, tasks and master directories: create, edit, list and export; case workflows link back to the parent case.
- Invoice register with GBP amounts stored as integer pence, lifecycle status and MI totals.
- Live dashboard counts, dated outstanding work, monthly calendar agenda and MI reports with CSV exports.
- Private case document upload/download (PDF, Word, JPEG/PNG, maximum 10 MB); download routes require staff case access. Documents are not exposed through public storage links.
- Case notes, activity history and per-user start/stop time tracking. Timers persist across requests; users can run one timer at a time.
- Client portal: an administrator grants access per case; clients see only assigned case references, names, statuses and shared messages. Internal documents, notes and finance are not exposed to clients.
- Company settings, staff approvals/permissions and profile/password updates. Trusted server operators can reset passwords through an Artisan command.

## Requirements

PHP 8.3 or newer (8.4 recommended), Composer 2, and SQLite or MySQL 8+. Standard Laravel PHP extensions are needed, including PDO and your database driver, mbstring, XML/DOM, ctype, curl, fileinfo, openssl, tokenizer and session. The lock file resolves packages against PHP 8.3. No Node.js build is needed for this application: CSS and the supplied logo are served from `public/`.

## Local installation

From this directory:

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan crm:create-admin
php artisan serve
```

The default environment uses SQLite. The migration command creates the database file when needed. The administrator command prompts for your name, email and a password of at least 12 characters; there are no shipped default credentials. Open the address printed by `artisan serve` and sign in.

For a fresh installation only, copy `.env.example`. Never overwrite an existing production environment or rotate its application key without a recovery plan.

For MySQL, create an empty database and user, then set these values in `.env` before running migrations:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database
DB_USERNAME=your_database_user
DB_PASSWORD="your_database_password"
```

Uncomment or add these entries; replace the SQLite connection entry. Keep credentials outside version control.

## cPanel deployment

1. Select PHP 8.3+ for the domain and CLI. Create a MySQL database and a database user with the necessary privileges.
2. Upload/extract the application into a directory outside `public_html`, for example `/home/ACCOUNT/mld-crm`.
3. Set the domain/subdomain document root to `/home/ACCOUNT/mld-crm/public`. Only the `public/` directory may be web-accessible. If your hosting plan cannot change the document root, ask the host to configure it; do not expose the whole project under `public_html`.
4. For the source ZIP run `composer install --no-dev --optimize-autoloader`. The deployment ZIP includes production dependencies already, so this step is optional there.
5. Copy `.env.example` to `.env` and configure your real MySQL credentials, `APP_URL=https://your-domain`, `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true` and `SESSION_ENCRYPT=true`. Enable HTTPS on the domain.
6. Make `storage/` and `bootstrap/cache/` writable by the PHP process using your host's ownership and permission model. Do not set the entire project to world-writable.
7. Run `php artisan key:generate`, `php artisan migrate --force`, and `php artisan crm:create-admin` once for a new installation.
8. Run `php artisan config:cache`, `php artisan route:cache` and `php artisan view:cache`.
9. Sign in, create a test case, add a note and upload/download a test document. Check staff permissions and client case grants before entering operational data.

Use the hosting provider's correct PHP executable if CLI PHP differs from the domain PHP. Set PHP `upload_max_filesize` to at least 10M and `post_max_size` above that (for example 12M). There is no queue worker or scheduler required for the included synchronous workflows.

Back up the database, `.env`/application key and `storage/app/private/` together; test restoration. Existing production installations must use `migrate`, never `migrate:fresh`.

## Account administration

Create staff or clients in System settings. Approve the account and choose staff permissions there. To assign a client a case, open the case, expand Client portal access, choose the client and grant access. Use the same control to revoke it.

A trusted server operator can run:

```sh
php artisan crm:reset-password person@example.com
```

It prompts for the new password and revokes database sessions. Credentials are not emailed automatically. Inactive users cannot access authenticated routes.

## Verification

```sh
composer install
php artisan test
```

Tests use an isolated in-memory SQLite database. The suite covers authentication, inactive users, permissions, case persistence, validation, document privacy, client-case isolation, escaping, CSV formula handling, timers, invoice precision, account approvals and screen rendering. See `VERIFICATION.md` for the performed checks.

## Scope and integration boundaries

The delivered workflows are functional, but this is not a claim that every decorative control or detailed field in the 900-line static mockup has been reproduced. Expert/provider names are entered as text; directory records are managed separately. Records use explicit status changes rather than an automated clinical or billing workflow. Cases can be archived; there is no destructive record-delete button.

Email/SMS delivery, invitation emails, payment collection, accounting-system sync, document generation/signing, external medical-provider APIs and automated reminders are not configured. Invoice status is manually maintained; this does not collect payments. The portal's messages are in-app only. The calendar is a monthly agenda. Uploaded files are type/size validated but not malware-scanned. No production hosting or MySQL server has been connected or tested in this session.

Before operational use, review the field set and staff-wide section permissions against your business requirements, configure your hosting/backups, and perform acceptance testing with your team.

## Source layout

- `app/Http/Controllers/`: authentication, record workflows, reporting, portal and settings.
- `app/Models/`: users and CRM records.
- `app/Http/Middleware/`: inactive-account enforcement.
- `config/crm.php`: section definitions, form fields and allowed workflow statuses.
- `database/migrations/`: database schema and constraints.
- `routes/web.php`: protected application routes.
- `resources/views/`: dynamic Blade screens.
- `public/`: public entry point, CSS and logo only.
- `tests/Feature/CrmTest.php`: functional and access-control tests.
