# Castellan

A self-hosted control panel for a small fleet of VPS and the sites running on them —
one dashboard for your **Contabo** VMs, **Cloudflare** DNS/TLS, **Virtualmin** and
**Coolify** sites, TLS-cert health, backups and **Uptime Kuma** monitoring, with
**Telegram** alerts.

Built with **Laravel 13 + Filament 4** on **PHP 8.6**. Designed to run privately
(behind Tailscale, a VPN, or Cloudflare Access) since it holds provider API keys and
SSH access to your servers.

> Named for the *castellan* — the keeper of a castle. This one keeps watch over your
> servers, certificates and backups.

## Features

- **Servers (Contabo):** live inventory, power actions (start / stop / restart) and
  on-demand snapshots, straight from the Contabo API.
- **Overview dashboard:** VPS running, Cloudflare zones, and sites up/down pulled from
  Uptime Kuma.
- **Cloudflare:** zones, DNS records and SSL mode.
- **Uptime Kuma:** reads monitor status directly from Kuma's SQLite over SSH (Kuma 3.x
  dropped the Prometheus `/metrics` endpoint).
- **SSH runner:** run health/maintenance commands on each box (updates, disk, services,
  trigger cert-renew / backups).
- **Telegram** notifications reuse your existing bot.

Roadmap: Domains/Certs resource with “renew now”, Backups page with “run now”, a per-box
agent for OS updates/disk/services, and realtime (Laravel Reverb).

## Requirements

- PHP 8.6, Composer
- A database (SQLite by default)
- SSH access from the app host to the managed boxes (key in `OPS_SSH_KEY`)
- Accounts/API access: Contabo API, Cloudflare API, a Telegram bot, an Uptime Kuma host

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# fill in .env (see the "Castellan integrations" section), then:
php artisan migrate
php artisan make:filament-user      # create your admin login
php artisan serve
```

Open `/admin`. All provider credentials and the managed-box list live in `.env`
(`OPS_BOXES` is a JSON array) — nothing environment-specific is committed.

Quick CLI snapshot without the UI:

```bash
php artisan ops:status
```

## Security

This panel can power-cycle servers, take snapshots, and read your providers. **Do not
expose it to the public internet.** Run it on a private network (Tailscale/VPN) or put
Cloudflare Access / an auth proxy in front. Keep `.env` and the SSH key readable only by
the web user.

## License

MIT — see [LICENSE](LICENSE).
