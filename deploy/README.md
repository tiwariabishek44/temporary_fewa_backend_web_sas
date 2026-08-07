# fewaoms-saas — Production Deploy

**TL;DR** — Push to `production` → image builds + deploys to `vps_main` (`fewaoms.com` + wildcard `*.fewaoms.com` for tenants) with smoke-tested rollback. ~60s end-to-end, ~2s FPM gap.

```
git push origin production
                 │
                 ▼
   GH Actions: build & push
   ghcr.io/fewatechnologies/fewaoms-saas-web:prod-<sha>
                 │
                 ▼
   ssh fewa@vps_main
   cd /home/fewa/projects/fewaoms-saas
   IMAGE_TAG=prod-<sha> ./scripts/deploy.sh
                 │
                 ▼
   snapshot → pull → recreate FPM (healthcheck) →
   migrate (central + tenants) → smoke test → DONE
                 │
                 └── (fail) auto-rollback to PREVIOUS_TAG
```

---

## One-shot setup (do this ONCE before first push)

### 1. GitHub repo secrets

Set in **Repo → Settings → Secrets and variables → Actions**:

| Secret | Value |
|---|---|
| `VPS_SSH_HOST` | vps_main hostname or IP |
| `VPS_SSH_USER` | `fewa` |
| `VPS_SSH_KEY`  | private key for `fewa@vps_main` (ed25519, no passphrase) |

> `GITHUB_TOKEN` is built-in — no extra GHCR token needed for the build job.

Generate a deploy keypair on your machine, install the **public** key on the VPS, paste the **private** key into `VPS_SSH_KEY`:

```bash
ssh-keygen -t ed25519 -f /tmp/fewaoms_deploy -N "" -C "gh-actions-fewaoms-saas"
ssh-copy-id -i /tmp/fewaoms_deploy.pub fewa@vps_main      # installs public key
cat /tmp/fewaoms_deploy                                    # → paste into VPS_SSH_KEY secret
rm /tmp/fewaoms_deploy /tmp/fewaoms_deploy.pub
```

### 2. VPS bootstrap

SSH into the VPS as `fewa` and create the deploy directory:

```bash
ssh fewa@vps_main

mkdir -p /home/fewa/projects/fewaoms-saas/{scripts,docker,env,snapshots}
cd       /home/fewa/projects/fewaoms-saas

# .env — controls compose (image tag + DB/Redis credentials)
cat > .env <<EOF
IMAGE_TAG=prod
MYSQL_ROOT_PASSWORD=$(openssl rand -base64 32 | tr -d '/+=')
MYSQL_PASSWORD=$(openssl rand -base64 32 | tr -d '/+=')
REDIS_PASSWORD=$(openssl rand -base64 32 | tr -d '/+=')
EOF
chmod 600 .env

# Save these — you'll paste them into env/.env.production below.
grep -E '^(MYSQL_|REDIS_)' .env
```

### 3. Laravel `env/.env.production`

```bash
nano /home/fewa/projects/fewaoms-saas/env/.env.production
```

Paste a real production `.env`. Critical keys:

```dotenv
APP_NAME=FewaOMS
APP_ENV=production
APP_KEY=                                # generate locally: php artisan key:generate --show
APP_DEBUG=false
APP_URL=https://fewaoms.com
APP_DOMAIN=fewaoms.com

DB_CONNECTION=mysql
DB_HOST=mysql                           # docker service name
DB_PORT=3306
DB_DATABASE=fewaoms_central
DB_USERNAME=fewaoms
DB_PASSWORD=                            # ← from step 2 (MYSQL_PASSWORD)
DB_CENTRAL_DATABASE=fewaoms_central

REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=                         # ← from step 2

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis
SESSION_LIFETIME=120

LOG_CHANNEL=stack
LOG_STACK=single
LOG_LEVEL=info

BROADCAST_CONNECTION=null
FILESYSTEM_DISK=local
```

```bash
chmod 600 /home/fewa/projects/fewaoms-saas/env/.env.production
```

### 4. Login GHCR on the VPS (so it can pull private images)

```bash
# On VPS, as fewa
echo "$GHCR_PAT" | docker login ghcr.io -u <your-github-user> --password-stdin
```

`GHCR_PAT` = a GitHub PAT with `read:packages` scope. Stored in `~/.docker/config.json`, used by `docker compose pull`.

### 5. Wildcard SSL (acme.sh + Cloudflare DNS-01)

We mirror the `zraby.com` pattern: `acme.sh` issues an EC-256 wildcard cert via DNS-01, installs to `/etc/ssl/fewaoms/`, and reloads nginx via NOPASSWD sudo. Renewal is automatic (acme.sh installs a daily cron).

```bash
# On VPS, as fewa
# 1. acme.sh is already installed at ~/.acme.sh/

# 2. Source the Cloudflare DNS token from cloudflare-management/.env
#    (or export manually if not co-located).
export CF_Token="<value of CF_TOKEN_DNS>"
export CF_Account_ID="<value of CF_ACCOUNT_ID>"

# 3. Issue (idempotent — re-running is fine)
~/.acme.sh/acme.sh --issue --dns dns_cf \
    -d fewaoms.com -d '*.fewaoms.com' \
    --keylength ec-256

# 4. Install + register reload hook (must do once; re-running is fine)
sudo install -d -m 755 -o fewa -g fewa /etc/ssl/fewaoms
~/.acme.sh/acme.sh --install-cert -d fewaoms.com --ecc \
    --key-file       /etc/ssl/fewaoms/fewaoms.com.key \
    --fullchain-file /etc/ssl/fewaoms/fewaoms.com.pem \
    --reloadcmd      'sudo systemctl reload nginx'
```

**Why this rather than certbot:** acme.sh DNS-01 is the convention used across all other domains on this VPS (`zraby.com`, soon others). It supports multiple CAs (defaults to ZeroSSL, falls back to Let's Encrypt). One renewal mechanism for the whole host is simpler than mixing certbot + acme.sh. Cloudflare records can stay grey (DNS-only) — DNS-01 doesn't require port 80/443 reachable, validation runs through TXT records.

**`fewa` already has** the required NOPASSWD sudo via `/etc/sudoers.d/fewa-nginx`:
```
fewa ALL=(ALL) NOPASSWD: /usr/bin/systemctl reload nginx
```

### 6. Host nginx site

The committed-on-VPS version of this file lives at
[`/etc/nginx/sites-available/fewaoms.conf`](#) and points at the
acme.sh-installed cert from §5 (`/etc/ssl/fewaoms/`). Skeleton:

```nginx
server {
    listen 80; listen [::]:80;
    server_name fewaoms.com *.fewaoms.com;
    location /.well-known/acme-challenge/ { root /var/www/html; }
    location / { return 301 https://$host$request_uri; }
}

server {
    listen 443 ssl http2;
    listen [::]:443 ssl http2;
    server_name fewaoms.com *.fewaoms.com;

    ssl_certificate     /etc/ssl/fewaoms/fewaoms.com.pem;
    ssl_certificate_key /etc/ssl/fewaoms/fewaoms.com.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_ciphers HIGH:!aNULL:!MD5;
    ssl_prefer_server_ciphers on;

    add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;

    client_max_body_size 100M;
    server_tokens off;

    location / {
        proxy_pass http://127.0.0.1:8094;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
        proxy_read_timeout 300s;
    }
}
```

The live config also includes a 301 redirect from the legacy
`oms.fewatech.com.np` (apex + wildcard) to the equivalent
`fewaoms.com` host, for completeness during the cutover window.

### 7. Cloudflare DNS records

For zone `fewaoms.com` (managed centrally in `~/cloudflare-management/`):

| Type | Name | Content | Proxy |
|---|---|---|---|
| A | `fewaoms.com` (apex) | `37.60.244.220` (`SRV_TECH_PROD`) | DNS-only (grey) |
| A | `*.fewaoms.com` | `37.60.244.220` | DNS-only (grey) |
| CNAME | `www.fewaoms.com` | `fewaoms.com` | DNS-only (grey) |

> All grey on purpose. With acme.sh DNS-01 issuing the cert ON THE VPS, proxying through Cloudflare would mask the VPS cert with Cloudflare's edge cert and break SNI for tenant subdomains. See `~/cloudflare-management/domains/fewaoms.com.md` for the live record table + history.

### 8. First deploy

The first build needs the image to exist on GHCR before `deploy.sh` can pull it. Two options:

**Option A — Manual first build & start (recommended):**
```bash
# On VPS:
cd /home/fewa/projects/fewaoms-saas

# Build the very first image once on the VPS (or run the GH Actions workflow first
# with workflow_dispatch — that pushes the image without trying to deploy from
# a missing-on-VPS compose file):
docker compose pull mysql redis     # pull infra
docker compose up -d mysql redis    # start data services
sleep 20                             # let mysql init

# Now trigger GH Actions workflow_dispatch from the GH UI to build & push first image.
# Then on VPS:
IMAGE_TAG=prod ./scripts/deploy.sh
```

**Option B — Push to `production` and let CI handle it:**
```bash
git checkout production
git merge --ff-only infra/docker-vps-prod    # merge the infra branch
git push origin production
# CI builds and deploys. First run only: deploy.sh will create containers from scratch.
```

### 9. Verify

```bash
# DNS / TLS
curl -I https://fewaoms.com/up
# Should return 200 (Laravel /up returns OK if app is healthy)

# Container health
ssh fewa@vps_main "docker ps --filter name=fewaoms- --format 'table {{.Names}}\t{{.Status}}'"
```

---

## Daily flow

```bash
# 1. Develop on main, merge to production
git checkout production
git merge main
git push origin production
```

That's it. CI handles the rest. Watch the run:
```bash
gh run watch
```

---

## Common operations

### Tail logs
```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose logs -f --tail=100 app"
```

### Run an artisan command
```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose exec app php artisan tinker"
```

### Manual rollback to a previous image tag
```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && IMAGE_TAG=prod-<old-sha> ./scripts/deploy.sh"
```

### Inspect last snapshot before rollback
```bash
ssh fewa@vps_main "ls -lh ~/projects/fewaoms-saas/snapshots/ | tail -5"
```

### Tenant DB ops (stancl/tenancy)
```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose exec app php artisan tenants:list"
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose exec app php artisan tenants:migrate"
```

### Queue worker required for tenant provisioning

The tenant create flow (and stancl's CreateDatabase + MigrateDatabase pipeline) is now
fully async (`shouldBeQueued(true)`). The supervisord stack inside the
`fewaoms-app` container must run a queue worker on the `provisioning` queue:

```bash
ssh fewa@vps_main "cd ~/projects/fewaoms-saas && docker compose exec app sh -c 'supervisorctl status'"
# Expect: queue-default and queue-tenants RUNNING; provisioning queue is consumed by queue-tenants
```

If a tenant create is stuck on the provisioning page with no log rows after 30s,
the worker isn't running. Restart with:

```bash
docker compose exec app sh -c 'supervisorctl restart all'
```

---

## Layout reference

```
/home/fewa/projects/fewaoms-saas/        (operator-managed)
├── docker-compose.yml                    ← synced from repo by CI
├── .env                                  ← VPS-only; IMAGE_TAG + DB passwords
├── env/
│   └── .env.production                   ← VPS-only; Laravel app env (secrets)
├── docker/                               ← synced from repo by CI
│   ├── nginx/site.conf
│   ├── php/{php.ini, www.conf, supervisord.conf}
│   └── mysql/init.sql
├── scripts/                              ← synced from repo by CI
│   ├── deploy.sh
│   └── pre-deploy-snapshot.sh
└── snapshots/<UTC-ts>_<tag>/             ← pre-deploy DB dumps + uploads tar (last 10 kept)
```

**What CI overwrites every deploy:** `docker-compose.yml`, `docker/`, `scripts/`.
**What CI never touches:** `.env`, `env/.env.production`, `snapshots/`, all named docker volumes.

---

## Troubleshooting

| Symptom | Check |
|---|---|
| CI fails at "Build & push image" | Look at Dockerfile build logs in the run; fix locally with `docker build .` |
| CI fails at "Run deploy on VPS" | SSH in, run `IMAGE_TAG=prod-<sha> ./scripts/deploy.sh` manually to see the exact error |
| Smoke test fails → auto-rollback | Logs in `docker compose logs app`. Check `env/.env.production` (APP_KEY set? DB creds correct?) |
| Subdomain 502s | New tenant DNS propagating? Cloudflare wildcard works only DNS-only. nginx error log: `sudo tail -f /var/log/nginx/error.log` |
| Tenant DB creation fails | Check `init.sql` ran: `docker compose exec mysql mysql -uroot -p"$MYSQL_ROOT_PASSWORD" -e "SHOW GRANTS FOR 'fewaoms'@'%'"`. Should include `tenant_%` & `fewaoms_%`. |
| Migrations partially applied + rollback | `php artisan migrate:status`. If schema changed, restore from `snapshots/<latest>/all-databases.sql.gz`. |
