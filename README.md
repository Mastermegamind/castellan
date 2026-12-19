# Castellan

**One private dashboard for a whole fleet of servers and the sites on them.**

Castellan pulls your infrastructure together — **Contabo** VPS, **Cloudflare** DNS/TLS,
**Virtualmin** and **Coolify** hosts, **Uptime Kuma** monitoring, TLS/domain expiry,
backups and billing — into a single [Filament](https://filamentphp.com) control panel,
with **Telegram** alerts. Built on **Laravel 13 + PHP 8.6**.

> Named for the *castellan*, the keeper of a castle. This one keeps watch over your
> servers, certificates, domains and bills.

---

## The goal of the system

Running a handful of VPS by hand means logging into Contabo for the VMs, Cloudflare for
DNS and TLS, each box's Virtualmin or Coolify for the sites, a separate monitor for
uptime, a terminal for SSH, and a mental note of when things renew. Castellan's goal is to
**collapse all of that into one place you can trust**, answering the questions you actually
ask day to day:

- **Where is this domain hosted** — which VPS is the origin, is it proxied, what SSL mode?
- **Is everything up**, and what's the uptime trend?
- **What's about to expire** — TLS certificates *and* domain registrations?
- **What needs paying**, and when?
- **Act on it** — restart or snapshot a VM, flip an SSL mode, trigger a renewal or backup —
  without opening five dashboards.

It is deliberately **self-hosted and private**: it holds provider API keys and SSH access
to your servers, so it is meant to run behind Tailscale/VPN or Cloudflare Access, never on
the open internet.

---

## What it does today

- **Servers (Contabo):** live VM inventory, power actions (start / stop / restart) and
  on-demand snapshots via the Contabo API.
- **Domains:** every Cloudflare zone mapped to **the VPS that hosts it** (origin IP →
  server), its proxied status and **SSL mode** (changeable inline — full/strict/flexible/off),
  with **uptime %, TLS-cert days remaining, and domain-registration expiry** from Uptime Kuma.
- **Overview dashboard:** VPS running, Cloudflare zones, and sites up/down at a glance.
- **Billing & payments:** track each cost (VPS, domains, services) with amount, cycle and
  due date; record payments (with history) that roll the due date forward; monthly/yearly
  status; **Telegram reminders** for anything due soon or overdue; a "Pay at Contabo" link to
  the Contabo control panel (Contabo has no pay-by-API, so settlement happens there).
- **Integrations (service layer):** Contabo, Cloudflare (zones/DNS CRUD/SSL/cache purge),
  Uptime Kuma (reads its SQLite — 3.x dropped `/metrics`), SSH runner, and **Virtualmin** /
  **Coolify** clients to read sites per box.
- **Alerts:** reuse your Telegram bot.

## Roadmap

- Full Cloudflare DNS record management UI (CRUD) on top of the existing client.
- Deeper Coolify & Virtualmin/Webmin management (deploy, restart, resource stats) in the UI.
- Per-box agent: OS updates available, disk, service health, cert-renew/backup triggers.
- Realtime updates via Laravel Reverb.
- Pluggable payment gateway for in-panel settlement.

## Stack

Laravel 13 · Filament 4 · PHP 8.6 · SQLite (default) · Telegram.

## Requirements

- PHP 8.6, Composer
- SSH access from the app host to the managed boxes (`OPS_SSH_KEY`)
- Accounts/API: Contabo API, Cloudflare API, a Telegram bot, an Uptime Kuma host, and
  (optional) Coolify API tokens

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
# fill in .env — see the "Castellan integrations" section
php artisan migrate
php artisan make:filament-user      # create your admin login
php artisan serve                   # then open /admin
```

Everything environment-specific lives in `.env`:

- `OPS_BOXES` — JSON array of your servers (`key`, `name`, `ssh`, `kind`, `contabo_id`)
- `CONTABO_*`, `CLOUDFLARE_*`, `TELEGRAM_*`, `KUMA_*`, `OPS_COOLIFY`, `CONTABO_PORTAL_URL`

Uptime Kuma data (uptime/cert/domain expiry) is read from Kuma's SQLite. Set `KUMA_SSH=local`
when Castellan runs **on the Kuma host** (reads via local `docker exec`, no SSH); otherwise
point it at `root@host` and authorize the app's SSH key there.

CLI snapshot without the UI:

```bash
php artisan ops:status      # Contabo VMs, Cloudflare zones, Kuma up/down
php artisan billing:remind  # Telegram reminder for bills due/overdue (scheduled daily)
```

## Security

Castellan can power-cycle servers, snapshot VMs, change DNS/TLS and read your providers.
**Do not expose it publicly.** Run it on a private network (Tailscale/VPN) or behind
Cloudflare Access. Keep `.env` and the SSH key readable only by the web user. No secrets or
real infrastructure details are committed — they all live in the ignored `.env`.

## License

MIT — see [LICENSE](LICENSE).
