# KnowledgeHub — Deployment Guide

Production runs on one VPS with Docker Compose at <https://knowledgehub-vn.duckdns.org>. Last checked against the repository and the server: 2026-12-05.

Source files: [`deploy/compose.production.yml`](../deploy/compose.production.yml), [`scripts/deploy-vps.sh`](../scripts/deploy-vps.sh), [`.github/workflows/deploy-vps.yml`](../.github/workflows/deploy-vps.yml). Local setup: [`DEV_CHEATSHEET.md`](DEV_CHEATSHEET.md). Queue and notebook details: [`LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md`](LOCAL_POSTGRES_NOTEBOOK_DEPLOY.md).

## How a request flows

```text
Browser
  -> nginx on the VPS host (80/443, certificate renewed by certbot)   not in this repository
  -> frontend (Next.js, 127.0.0.1:3000)
  -> /api/* rewritten to the Compose nginx (deploy/nginx.web.conf)
  -> backend (Laravel, PHP-FPM)
```

Frontend and API share one host, so the session cookie is first-party and CORS is not involved for the web app.

| Compose service | Role |
|---|---|
| `frontend` | Next.js production build (`deploy/frontend.Dockerfile`), bound to `127.0.0.1:3000` |
| `nginx` | Serves Laravel to the frontend, bound to `127.0.0.1:8080` |
| `backend` | PHP 8.3 FPM (`deploy/backend.Dockerfile`), runs `config:cache` at start |
| `worker` | Same image, processes the `notebooks` and `agent-courses` database queues |
| `ai-service` | FastAPI, internal network only |

The Compose project is `knowledgehub-web`. PostgreSQL (with pgvector) is a separate project in `/opt/knowledgehub-infra` on the external network `knowledgehub-production`; its files are not in this repository.

| On the VPS | Path |
|---|---|
| Code checkout | `/opt/knowledgehub` |
| Backend environment | `/home/azureuser/knowledgehub.env` (`env_file` of `backend` and `worker`) |
| AI service environment | `/opt/knowledgehub-infra/ai.env` |
| Database owner credentials (migrations) | `/opt/knowledgehub-infra/.env` |
| Notebook files | `/opt/knowledgehub-data/notebooks` |
| Database dumps made before each deploy | `/opt/knowledgehub-infra/backups` |

## Deploy

1. Merge into `dev` and wait for **Runtime CI** on that push to succeed.
2. GitHub → Actions → **Deploy VPS** → Run workflow on `dev`, with the full SHA of the current `dev` commit and the ID of that CI run. Nothing deploys automatically.
3. The workflow checks the CI run, copies `scripts/deploy-vps.sh` to the server and runs it: build images, stop the worker, dump the database, `php artisan migrate --force`, apply grants, `up -d`, then check `/up` and `/login` on localhost.
4. Check the site: <https://knowledgehub-vn.duckdns.org/login> loads and <https://knowledgehub-vn.duckdns.org/api/v1/categories> returns 200; sign in and try what the release changed.

Notes:

- The script refuses a checkout with local changes, and any SHA that is not the current `origin/dev`.
- New quiz and agent-draft tables are granted to `knowledgehub_app` by the deploy script; their migrations add a role-specific RLS policy when that role exists.
- Repository secrets used by the workflow: `VPS_HOST`, `VPS_USER`, `VPS_SSH_KEY`, `VPS_KNOWN_HOSTS` (GitHub environment `Production`).
- Never run `migrate:fresh`, `db:wipe`, seeders or PHPUnit against production.

## Environment variables

Values live only on the server, never in Git. After editing the backend file, recreate the containers that read it (configuration is cached at start; nginx is recreated so it finds the new backend):

```bash
cd /opt/knowledgehub
sudo docker compose -p knowledgehub-web -f deploy/compose.production.yml up -d --force-recreate backend worker nginx
```

Main backend settings (placeholders; [`backend/.env.example`](../backend/.env.example) lists the rest):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=<generated Laravel key>
APP_URL=https://knowledgehub-vn.duckdns.org
FRONTEND_URL=https://knowledgehub-vn.duckdns.org
SANCTUM_STATEFUL_DOMAINS=knowledgehub-vn.duckdns.org
SESSION_SECURE_COOKIE=true
TRUSTED_PROXIES=<proxy addresses>

DB_CONNECTION=pgsql
DB_HOST=<database host on the production network>
DB_PORT=5432
DB_DATABASE=<database>
DB_USERNAME=<web role>
DB_PASSWORD=<password>

GOOGLE_CLIENT_ID=<google-oauth-client-id>
GOOGLE_CLIENT_SECRET=<google-oauth-client-secret>
GOOGLE_REDIRECT_URI=https://knowledgehub-vn.duckdns.org/api/auth/google/callback
GOOGLE_ALLOWED_DOMAINS=gmail.com,*.edu,*.edu.vn

TURNSTILE_SECRET_KEY=<turnstile-secret-key>

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=<gmail-address>
MAIL_PASSWORD=<gmail-app-password>
MAIL_SCHEME=
MAIL_FROM_ADDRESS=<gmail-address>
MAIL_FROM_NAME=KnowledgeHub

AI_SERVICE_TOKEN=<shared-private-token>
AI_CHAT_ENABLED=true
AI_AGENTS_ENABLED=<true|false>
AI_AGENT_COURSES_ENABLED=<true|false>
AI_AGENT_ADMIN_ENABLED=<true|false>
```

The Compose file overrides `DB_URL`, `QUEUE_CONNECTION`, `DB_QUEUE_RETRY_AFTER`, `AI_SERVICE_URL` and `LOG_CHANNEL`. The AI service file holds at least `AI_SERVICE_TOKEN` (same value as the backend) and `DEEPSEEK_API_KEY`.

Frontend settings are fixed at build time in `deploy/frontend.Dockerfile`: `NEXT_PUBLIC_API_URL=/api`, `BACKEND_INTERNAL_URL=http://nginx` and `NEXT_PUBLIC_TURNSTILE_SITE_KEY` (public by design). Changing them needs a commit and a deploy.

## Google sign-in, CAPTCHA and email

Decisions: [Google sign-in](decisions/2026-11-13-google-sign-in.md), [email verification and password reset](decisions/2026-11-21-email-verification-and-password-reset.md), [CAPTCHA](decisions/2026-11-21-captcha-turnstile.md).

### Google Cloud Console

1. APIs & Services → OAuth consent screen: publishing status **In production** (in Testing mode only listed test users can sign in).
2. APIs & Services → Credentials → the OAuth client (Web application) → **Authorized redirect URIs**: `https://knowledgehub-vn.duckdns.org/api/auth/google/callback`. It must match `GOOGLE_REDIRECT_URI` exactly.
3. Put the client id and secret in the backend environment file.

### Cloudflare Turnstile

1. Cloudflare dashboard → Turnstile → widget with hostname `knowledgehub-vn.duckdns.org` only (development uses Cloudflare's test keys).
2. **Secret key** → `TURNSTILE_SECRET_KEY` on the server. **Site key** → `NEXT_PUBLIC_TURNSTILE_SITE_KEY` in `deploy/frontend.Dockerfile`.

### Gmail SMTP

1. Use a Google account dedicated to the project and turn on **2-Step Verification**.
2. Create an **app password** (<https://myaccount.google.com/apppasswords>) and put it in `MAIL_PASSWORD` without spaces. It is not the account password. `MAIL_USERNAME` and `MAIL_FROM_ADDRESS` are that Gmail address; leave `MAIL_SCHEME` empty (STARTTLS on 587).
3. Limit: about 500 emails per day. Mail stops if the account is locked or the app password is revoked (changing the account password revokes it).
4. The server must be able to connect out on port 587.

### Try the mail flow

1. Register with a real mailbox and solve the CAPTCHA.
2. Open the mail (check Spam), click the link within 60 minutes and enter the password used at registration.
3. Use "Forgot password", set a new password and confirm other sessions were signed out.
4. If nothing arrives, check `backend` logs for SMTP errors, then the Gmail account's Sent folder and security alerts.

## Logs and rollback

```bash
cd /opt/knowledgehub
sudo docker compose -p knowledgehub-web -f deploy/compose.production.yml ps
sudo docker compose -p knowledgehub-web -f deploy/compose.production.yml logs --tail 100 backend worker ai-service
```

To roll code back, revert on `dev` and deploy again (the script only accepts the current `dev`). Do not restore the database automatically: users may have written data since the dump. For data loss, exposed credentials or destructive SQL, stop deploying, revoke the credentials, keep logs and backups.

## Known gaps

- No cron or scheduler was found on the VPS, so the scheduled commands in `backend/routes/console.php` (AI retention purge, agent state purge) do not appear to run there.
- `.github/workflows/ai-retention.yml` and `ai-service-keepwarm.yml` still call the old Render URLs.
- The only database backups found are the pre-deploy dumps, on the same machine. A restore has not been documented or tested.
- No zero-downtime deploy or automated rollback.
- The host nginx configuration and the database Compose files are not versioned here.

## Shared development database (Supabase)

The production database is the one on the VPS, not Supabase. Before applying a migration to a shared or managed database: confirm which project it is, confirm a backup and restore path, review the migration for data loss, test it on a disposable database, then apply it once with `php artisan migrate`. Never run `migrate:fresh` there. Never put a database password or `service_role` key in a `NEXT_PUBLIC_*` variable.

## Previous deployment (no longer used)

The web app was previously hosted on Vercel (frontend) and Render (Laravel API and AI service) with Supabase PostgreSQL. Those instructions were removed; see this file's Git history. [`team/context-packs/deployment-hosting.md`](team/context-packs/deployment-hosting.md) still describes that setup.
