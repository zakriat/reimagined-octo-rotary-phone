# Deploying ML Doctors CRM on Coolify

The repository builds one Docker image (`Dockerfile`): PHP 8.3 + Nginx on port **8080**, with the Laravel
scheduler (hourly Xero sync) running inside the same container. On every start it runs `storage:link`,
`migrate --force` and the config/route/view caches automatically.

Patient documents are **never** in git or in the image. They live on a Coolify volume mounted at
`/var/www/html/storage/app`.

---

## 1. Create the database (Coolify)

1. **+ New → Database → MySQL** (version 8.4, the same as the local copy).
2. Note its **internal hostname**, database name, user and password: they become `DB_*` below.
3. **Backups:** turn on scheduled backups (daily), ideally to S3 / Backblaze storage.

## 2. Import the database

On the Mac (EnvKit's MySQL). The password is read from `.env` and never printed:

```bash
cd ~/Downloads/ml-doctors-crm
MYSQL_PWD="$(grep '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '"')" \
  "$HOME/Library/Application Support/EnvKit/services/mysql/8.4.11/bin/mysqldump" \
  -h 127.0.0.1 -P 3306 -u root --single-transaction --routines --triggers --no-tablespaces \
  --set-gtid-purged=OFF ml_doctors_crm | gzip > ~/crm-db.sql.gz
```

Copy it to the server and load it into the Coolify MySQL container:

```bash
scp ~/crm-db.sql.gz root@YOUR_SERVER:/root/
ssh root@YOUR_SERVER
docker ps --format '{{.Names}}  {{.Image}}' | grep mysql          # note the MySQL container name
gunzip -c /root/crm-db.sql.gz | docker exec -i MYSQL_CONTAINER \
  sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'
docker exec MYSQL_CONTAINER sh -c 'mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" \
  -e "SELECT module, COUNT(*) FROM crm_records GROUP BY module; SELECT COUNT(*) AS documents FROM documents; TRUNCATE sessions;"'
rm /root/crm-db.sql.gz                                              # the dump contains patient data
```

Expect the same counts as the local CRM (e.g. 128 cases including 2 archived, 287 documents). Delete
`~/crm-db.sql.gz` from the Mac once the live site is checked.

## 3. Create the application (Coolify)

1. **+ New → Application → Private repository** (GitHub App or deploy key), branch `main`.
2. **Build pack: Dockerfile.** **Ports exposes: 8080.**
3. **Domain:** `https://crm.your-domain` (Coolify issues the HTTPS certificate).
4. **Health check:** path `/healthcheck`, port 8080.
5. **Persistent storage → Volume:** name `crm-files`, destination path `/var/www/html/storage/app`.
6. **Environment variables** (mark secrets as *not* build variables):

| Variable | Value |
|---|---|
| `APP_NAME` | `ML Doctors CRM` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://crm.your-domain` |
| `APP_KEY` | **copy exactly from the local `.env`**: saved Xero tokens and other encrypted data need it |
| `DB_CONNECTION` | `mysql` |
| `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | from the Coolify MySQL service |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `database` |
| `SESSION_SECURE_COOKIE` | `true` |
| `LOG_CHANNEL` | `stderr` (shows in Coolify's logs) |
| `LOG_LEVEL` | `warning` |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` | your real email provider (not Mailpit) |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | an address on your own domain / `ML Doctors` |
| `XERO_MODE`, `XERO_CLIENT_ID`, `XERO_CLIENT_SECRET`, `XERO_SCOPES` | same as local |
| `XERO_REDIRECT_URI` | `https://crm.your-domain/xero/callback` |
| `OPENAI_API_KEY`, `OPENAI_MODEL`, `OPENAI_FALLBACK_MODEL`, `OPENAI_TIMEOUT` | same as local |
| `GOTENBERG_URL`, `GOTENBERG_AUTH_USER`, `GOTENBERG_AUTH_PASSWORD`, `GOTENBERG_TIMEOUT`, `GOTENBERG_CONNECT_TIMEOUT` | same as local |

7. **Deploy.** The log should end with the migrations, `php artisan optimize` and
   `✅ NGINX + PHP-FPM is running correctly.`

## 4. Copy the documents

On the Mac (about 111 MB, 248 files):

```bash
cd ~/Downloads/ml-doctors-crm/storage/app
COPYFILE_DISABLE=1 tar --exclude .DS_Store -czf ~/crm-files.tar.gz private public
scp ~/crm-files.tar.gz root@YOUR_SERVER:/root/
```

On the server, unpack it into the running app container (the files end up owned by `www-data`):

```bash
ssh root@YOUR_SERVER
docker ps --format '{{.Names}}  {{.Image}}'                       # note the app container name
docker cp /root/crm-files.tar.gz APP_CONTAINER:/tmp/crm-files.tar.gz
docker exec APP_CONTAINER sh -c 'cd /var/www/html/storage/app && tar -xzf /tmp/crm-files.tar.gz && rm /tmp/crm-files.tar.gz \
  && find private public -type f ! -name .gitignore | wc -l'
rm /root/crm-files.tar.gz
```

The count should be **248**. Delete `~/crm-files.tar.gz` from the Mac afterwards.

## 5. Outside services

- **Xero:** in the Xero developer portal add `https://crm.your-domain/xero/callback` as a redirect URI.
  If Company Financials says Xero isn't connected, reconnect it, then press **Sync now** once.
- **Email:** send yourself an invitation from *System Settings → Access & Users*.
- **Gotenberg:** make sure it accepts requests from the Coolify server, then upload a Word file to a test case.

## 6. Switch-over checklist

1. Stop using the local CRM. Don't run the Xero sync locally any more (only the server should sync).
2. Repeat steps 2 and 4 for a final copy if anything changed since the first import.
3. Sign in as Super Admin and check: dashboard counts, a case page, open a case document and an expert
   compliance file, create a test case (next reference shown on *New Instructions*), an invitation email,
   Xero sync.
4. If anything is wrong, the local CRM is untouched: keep working there and fix the server.

## Updating later

Push to `main` and press **Redeploy** in Coolify (or turn on automatic deploys). Database changes run
automatically on start; documents stay on the `crm-files` volume.
