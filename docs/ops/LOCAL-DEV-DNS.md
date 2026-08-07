# Local Dev DNS — Multi-Tenant Subdomain Resolution

The Flutter mobile app calls **two** API hosts:

| Role    | Local                             | Production                               |
|---------|-----------------------------------|------------------------------------------|
| Central | `http://fewaoms.test/api/v1/orgs` | `https://fewaoms.com/api/v1/orgs`        |
| Tenant  | `http://<slug>.fewaoms.test/...`  | `https://<slug>.fewaoms.com/api/v1/...`  |

Tenant resolution is **subdomain-based** (stancl/tenancy `InitializeTenancyByDomainOrSubdomain`), so the dev machine must resolve `*.fewaoms.test` to `127.0.0.1` and an HTTP server must accept any subdomain on `:80`.

The recommended local setup is **dnsmasq + nginx**. A quick `/etc/hosts` fallback is documented at the bottom.

---

## Recommended: dnsmasq + nginx wildcard

### 1. Install dnsmasq

```bash
sudo apt update
sudo apt install dnsmasq nginx php-fpm
```

### 2. Configure dnsmasq

Most modern Ubuntu/Debian systems run `systemd-resolved` on port 53. Disable its stub listener so dnsmasq can bind:

```bash
sudo mkdir -p /etc/systemd/resolved.conf.d
sudo tee /etc/systemd/resolved.conf.d/disable-stub.conf >/dev/null <<'EOF'
[Resolve]
DNSStubListener=no
EOF
sudo systemctl restart systemd-resolved
sudo ln -sf /run/systemd/resolve/resolv.conf /etc/resolv.conf
```

Add the wildcard mapping:

```bash
sudo tee /etc/dnsmasq.d/fewaoms.conf >/dev/null <<'EOF'
# Resolve all *.fewaoms.test (and fewaoms.test itself) to localhost
address=/fewaoms.test/127.0.0.1
EOF
sudo systemctl enable --now dnsmasq
```

Verify:

```bash
getent hosts fewaoms.test         # → 127.0.0.1 fewaoms.test
getent hosts org1.fewaoms.test    # → 127.0.0.1 org1.fewaoms.test
getent hosts namf.fewaoms.test    # → 127.0.0.1 namf.fewaoms.test
```

### 3. nginx vhost (wildcard)

Replace `/path/to/fewaoms-saas/web/public` with the absolute path on your machine:

```nginx
# /etc/nginx/sites-available/fewaoms.test
server {
    listen 80;
    server_name fewaoms.test *.fewaoms.test;

    root /home/nexus-roshan/Projects/fewa-technologies/fewaoms-saas/web/public;
    index index.php;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }

    client_max_body_size 64M;
}
```

> Adjust `php8.3-fpm.sock` to your PHP version (`ls /run/php/`).

```bash
sudo ln -sf /etc/nginx/sites-available/fewaoms.test /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

The `public/` folder needs to be readable by the `www-data` user — either set `chmod g+rx` on parent directories, or run `php-fpm` as your own user via a custom pool (search `pool.d/www.conf` for `user = www-data` and change to your username; restart php-fpm).

### 4. .env wiring

Set in `web/.env`:

```dotenv
APP_URL=http://fewaoms.test
APP_DOMAIN=fewaoms.test
TENANCY_CENTRAL_DOMAINS=fewaoms.test

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_DATABASE=oms_20
DB_CENTRAL_DATABASE=fewaoms_central
# ... DB_USERNAME / DB_PASSWORD as configured

FIRST_TENANT_SLUG=org1
FIRST_TENANT_NAME="Fewa OMS"
FIRST_TENANT_ADMIN_EMAIL=admin@fewaoms.test
```

The seeder stores the bare subdomain (`org1`) in the `domains` table; the controller assembles `org1.fewaoms.test` at runtime from `APP_DOMAIN`.

### 5. Verify the dual-URL works

```bash
# Central API — list endpoint
curl -s http://fewaoms.test/api/v1/orgs | jq .

# Central API — single lookup
curl -s http://fewaoms.test/api/v1/orgs/org1 | jq .

# Tenant API — should resolve into oms_20 and require auth
curl -s http://org1.fewaoms.test/api/v1/meta/config | jq .
```

If the tenant call returns a "tenant not found" or hits the central routes, double-check that `org1.fewaoms.test` is **not** in `TENANCY_CENTRAL_DOMAINS` — only `fewaoms.test` itself should be central.

---

## Adding new tenant subdomains

No DNS changes needed — the wildcard `address=/fewaoms.test/127.0.0.1` resolves any subdomain. nginx already serves any subdomain via `server_name *.fewaoms.test`. To register a new tenant for testing:

```bash
php artisan tinker
>>> $t = \App\Models\Tenant::create([
...   'id' => 'namf', 'slug' => 'namf', 'name' => 'Nepal Auto Mechanics Federation',
...   'status' => 'active', 'admin_email' => 'admin@namf.test', 'admin_name' => 'Admin',
... ]);
>>> $t->domains()->create(['domain' => 'namf', 'is_primary' => true, 'is_verified' => true]);
```

`http://namf.fewaoms.test/...` is now a fully-resolving tenant URL.

---

## Production analogue

| Concern | Local                            | Production                                                                 |
|---------|----------------------------------|----------------------------------------------------------------------------|
| DNS     | dnsmasq wildcard `*.fewaoms.test` | DNS A-record `*.fewaoms.com` → server IP at registrar                       |
| TLS     | none (HTTP)                       | Wildcard cert for `*.fewaoms.com` (Let's Encrypt DNS-01 or ACME wildcard)   |
| Custom domains | n/a                          | Per-tenant `domains` row + per-domain Let's Encrypt cert via certbot/acme   |
| Web server | nginx with `server_name *.fewaoms.test` | nginx with `server_name fewaoms.com *.fewaoms.com;` + per-custom-domain server blocks generated when tenants verify |

Production wildcard cert (DNS-01 with certbot + your DNS provider):

```bash
sudo certbot certonly --manual --preferred-challenges=dns \
  -d 'fewaoms.com' -d '*.fewaoms.com' \
  --agree-tos --email tech.fewa@gmail.com
```

Custom-domain certs (per-tenant) are issued on-demand when a tenant verifies their CNAME — typically wired via a background job that calls `certbot certonly --webroot ...` after the `domains.is_verified` flag flips.

---

## Quick fallback: /etc/hosts (no dnsmasq)

For one-off testing without dnsmasq, append to `/etc/hosts` for each known slug:

```
127.0.0.1 fewaoms.test
127.0.0.1 org1.fewaoms.test
127.0.0.1 namf.fewaoms.test
```

Combined with the same nginx vhost above. Drawback: every new tenant slug needs a manual hosts edit. **Not viable** if you'll be onboarding orgs through the superadmin panel during dev.

---

## Troubleshooting

| Symptom | Likely cause | Fix |
|---------|--------------|-----|
| `getent hosts fewaoms.test` → no result | systemd-resolved still owns :53, dnsmasq didn't bind | `sudo ss -lnup sport = :53` — kill the stub listener, reload dnsmasq |
| nginx 502 Bad Gateway | php-fpm socket path wrong | `ls /run/php/` and update `fastcgi_pass` |
| All requests hit central routes (no tenant resolution) | Subdomain treated as central | Check `TENANCY_CENTRAL_DOMAINS` env — must be just `fewaoms.test`, not `*.fewaoms.test` |
| "Tenant could not be identified" on `org1.fewaoms.test` | Domain row missing | Re-run `FirstTenantSeeder` or insert a row in `domains` table |
| Browser caches HSTS from a real domain | localhost ↔ HSTS conflict | Use `curl` for testing, or use a different TLD (`.localhost` is reserved but works for many tools) |
