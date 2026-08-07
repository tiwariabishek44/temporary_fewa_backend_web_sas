<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Public server IP (A-record verification target)
    |--------------------------------------------------------------------------
    |
    | The IPv4 address tenants must point their custom domain's A record at.
    | Used both for the DNS instructions shown in the tenant admin UI and as the
    | accepted value for A-record-based ownership verification. Leave empty to
    | disable A-record verification (TXT verification still works).
    |
    */
    'server_ip' => env('CUSTOM_DOMAIN_SERVER_IP', ''),

    /*
    |--------------------------------------------------------------------------
    | Canonical-host redirect behaviour
    |--------------------------------------------------------------------------
    |
    | force_https  — 301 http -> https on tenant hosts (skip in local/testing).
    | www_policy   — 'strip' (redirect www.foo -> foo), 'keep' (no www handling).
    | redirect_to_canonical — when a tenant has a verified+ssl-active primary
    |   custom domain, 301 any *other* host (e.g. the original subdomain) to it.
    |
    */
    'force_https' => env('CUSTOM_DOMAIN_FORCE_HTTPS', true),
    'www_policy' => env('CUSTOM_DOMAIN_WWW_POLICY', 'strip'),
    'redirect_to_canonical' => env('CUSTOM_DOMAIN_REDIRECT_TO_CANONICAL', true),

    /*
    |--------------------------------------------------------------------------
    | TLS provisioning (OPS, not app)
    |--------------------------------------------------------------------------
    |
    | IMPORTANT: Laravel does NOT issue certificates. ssl_status on the domains
    | row is an app-layer workflow flag only. Per-domain certificates are
    | provisioned on the host (certbot --nginx, or Cloudflare for SaaS / Custom
    | Hostnames) as a separate operational step. Once a cert is live, an operator
    | (or an ops webhook) flips ssl_status to 'active', which then allows the
    | domain to become canonical. See docs/50-ops/custom-domains.md.
    |
    */
    'ssl_provisioning' => env('CUSTOM_DOMAIN_SSL_PROVISIONING', 'manual'), // manual|certbot|cloudflare

];
