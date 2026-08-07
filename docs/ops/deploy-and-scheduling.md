# Deployment & Scheduling Guide

## Server Architecture

### Zero-Downtime Release Structure

```
~/oms/                          ← deploy base
├── releases/                   ← one directory per deploy
│   ├── abc123def.../           ← release (git SHA)
│   │   ├── .env → shared/.env
│   │   ├── storage/ → shared/storage/
│   │   ├── public/storage → shared/storage/app/public
│   │   ├── app/, config/, routes/, vendor/, ...
│   │   └── public/build/       ← Vite assets (uploaded per release)
│   ├── def456ghi.../
│   └── ...
├── shared/                     ← persistent across all releases
│   ├── .env                    ← app config (NEVER in git)
│   └── storage/
│       ├── app/
│       │   ├── firebase/       ← FCM service account (chmod 700)
│       │   │   └── service-account.json (chmod 600)
│       │   ├── private/        ← member documents
│       │   └── public/         ← public uploads
│       ├── framework/
│       │   ├── cache/
│       │   ├── sessions/
│       │   └── views/
│       └── logs/
├── current → releases/<latest> ← symlink to active release (atomic swap)
└── previous → releases/<prev>  ← symlink for instant rollback

~/oms.fewatech.com.np → ~/oms/current  ← cPanel subdomain docroot
```

### How Zero-Downtime Works

1. New release is prepared in `releases/<sha>/` — site still serves old code
2. Composer install, migrations, cache — all happen on the NEW release (not live)
3. `ln -sfn ... current_new && mv -Tf current_new current` — **atomic swap** (< 1ms)
4. Users instantly see the new code — no 500 errors, no broken state
5. If health check fails → swap back to `previous` in < 1 second

### What's Shared (Persists Across Deploys)

| Path | Purpose |
|------|---------|
| `shared/.env` | Application config, DB creds, FCM config, mail config |
| `shared/storage/app/firebase/` | Firebase service account JSON (chmod 600) |
| `shared/storage/app/private/` | Uploaded member documents |
| `shared/storage/app/public/` | Public uploads (avatars, banners) |
| `shared/storage/framework/` | Laravel cache, sessions, compiled views |
| `shared/storage/logs/` | Application logs |

### What's Per-Release

| Path | Purpose |
|------|---------|
| `app/`, `config/`, `routes/`, etc. | Application code |
| `vendor/` | Composer dependencies (installed fresh per release) |
| `public/build/` | Vite-compiled JS/CSS (built on GitHub, uploaded per release) |
| `bootstrap/cache/` | Config/route/event caches (rebuilt per release) |

---

## CI/CD Workflow (`.github/workflows/deploy.yml`)

Trigger: push to `production` branch

```
GitHub Actions                          Server (cPanel)
─────────────                          ─────────────────
1. Checkout code
2. npm ci + npm run build
3. tar built assets
4. SSH Setup
                                       5. git clone → releases/<sha>/
                                       6. Symlink .env + storage/ from shared/
                                       7. composer install --no-dev
                                       8. Upload Vite assets → public/build/
                                       9. php artisan migrate
                                      10. config:cache, route:cache, view:cache
                                      11. Atomic symlink swap (current → new)
                                      12. queue:restart
                                      13. Health check (curl)
                                      14. On failure → rollback to previous
                                      15. Prune old releases (keep 5)
```

### Rollback

Automatic on health check failure. Manual rollback:
```bash
ssh fewatech
cd ~/oms
PREV=$(readlink -f previous)
ln -sfn "$PREV" current_new && mv -Tf current_new current
cd current && php artisan config:cache && php artisan route:cache && php artisan view:cache
```

---

## Scheduled Tasks

### Laravel Scheduler (`Kernel.php`)

| Schedule | Command | Purpose |
|----------|---------|---------|
| Daily 00:05 | `membership:process-renewals` | Invoice generation, reminders, expiration |
| Every 5 min | `notices:dispatch-scheduled` | Auto-publish scheduled notices |
| Every 1 min | `queue:work --stop-when-empty --max-time=55 --tries=3` | Process queued jobs (push, email, SMS) |

### Cron Setup

**cPanel (current):**
```
* * * * * cd /home8/fewatech/oms/current && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```

Note: path uses `/oms/current` (follows symlink to active release).

**VPS (future migration):**
```
* * * * * cd /var/www/oms/current && php artisan schedule:run >> /dev/null 2>&1
```

On VPS, you can optionally replace the scheduler-based queue worker with a persistent systemd service:
```ini
[Unit]
Description=FewaOMS Queue Worker
After=network.target

[Service]
User=www-data
Restart=always
RestartSec=5
WorkingDirectory=/var/www/oms/current
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600

[Install]
WantedBy=multi-user.target
```

Then remove the `queue:work` schedule entry from `Kernel.php` to avoid duplicate workers.

---

## Server Migration Checklist

When moving to a new server:

1. **Recreate the release structure:**
   ```bash
   mkdir -p ~/oms/{releases,shared/storage/app/{firebase,private,public},shared/storage/framework/{cache,sessions,views},shared/storage/logs}
   chmod 700 ~/oms/shared/storage/app/firebase
   ```

2. **Copy persistent files from old server:**
   ```bash
   scp old-server:~/oms/shared/.env ~/oms/shared/.env
   scp old-server:~/oms/shared/storage/app/firebase/service-account.json ~/oms/shared/storage/app/firebase/
   scp -r old-server:~/oms/shared/storage/app/private/ ~/oms/shared/storage/app/
   scp -r old-server:~/oms/shared/storage/app/public/ ~/oms/shared/storage/app/
   chmod 600 ~/oms/shared/storage/app/firebase/service-account.json
   ```

3. **Update `.env`** with new DB credentials, mail config, etc.

4. **Set up cron:**
   ```bash
   crontab -e
   # Add: * * * * * cd ~/oms/current && php artisan schedule:run >> /dev/null 2>&1
   ```

5. **Deploy** by pushing to `production` branch (workflow handles the rest)

6. **Update GitHub Secrets** if SSH host/user/key changed:
   - `FEWATECH_SSH_HOST`
   - `FEWATECH_SSH_USER`
   - `FEWATECH_SSH_KEY`

7. **Update DNS** to point `oms.fewatech.com.np` to new server IP

---

## Firebase Service Account

- **File:** `shared/storage/app/firebase/service-account.json`
- **Permissions:** dir=700, file=600
- **Referenced by:** `FCM_SERVICE_ACCOUNT_PATH=firebase/service-account.json` in `.env`
- **Regenerate:** Firebase Console → Project Settings → Service Accounts → Generate New Private Key
- **CI/CD safe:** Lives in `shared/` — never touched by deploys

## Tenant runtime file cleanup

The Laravel scheduler runs `php artisan tenants:clear-runtime` daily at 04:00.
This deletes ephemeral secret materializer files older than 24 hours under
`storage/app/tenant_runtime/<tenant_id>/`. Files are recreated on demand by
`TenantSecretFile::materialize()`.

No VPS-side cron is needed beyond the existing scheduler entry that runs
`php artisan schedule:run` every minute.
