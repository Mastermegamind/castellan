<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

class DomainMap
{
    public function __construct(
        protected CloudflareClient $cf,
        protected KumaReader $kuma,
    ) {}

    /** IP => box name, from OPS_BOXES. */
    protected function ipToBox(): array
    {
        $map = [];
        foreach (config('ops.boxes') as $b) {
            if (preg_match('/@([\d.]+)/', $b['ssh'] ?? '', $m)) {
                $map[$m[1]] = $b['name'];
            }
        }

        return $map;
    }

    /** One row per Cloudflare zone: where it's hosted + CF SSL + Kuma uptime/cert/registration expiry. */
    public function rows(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('ops.domainmap');
        }

        return Cache::remember('ops.domainmap', 120, function () {
            $ipToBox = $this->ipToBox();

            $monitors = [];
            $domExp = [];
            try {
                $monitors = $this->kuma->monitors();
            } catch (\Throwable $e) {
            }
            try {
                foreach ($this->kuma->domains() as $d) {
                    // Kuma stores "Invalid Date" for ccTLDs whose WHOIS it can't parse
                    $domExp[$d['domain']] = preg_match('/^\d{4}-\d\d-\d\d/', (string) $d['expiry']) ? $d['expiry'] : null;
                }
            } catch (\Throwable $e) {
            }

            $rows = [];
            foreach ($this->cf->zones() as $z) {
                $zid = $z['id'];
                $name = $z['name'];

                $ssl = null;
                $origin = null;
                try {
                    $ssl = $this->cf->sslMode($zid);
                    $origin = $this->cf->originIp($zid, $name);
                } catch (\Throwable $e) {
                }

                $host = $origin
                    ? ($ipToBox[$origin] ?? 'external')
                    : '—';

                $mon = null;
                foreach ($monitors as $m) {
                    if (! empty($m['url']) && str_contains($m['url'], $name)) {
                        $mon = $m;
                        break;
                    }
                }

                $rows[] = [
                    'domain' => $name,
                    'zone_id' => $zid,
                    'origin' => $origin,
                    'host' => $host,
                    'ssl' => $ssl,
                    'status' => $mon['status'] ?? null,
                    'uptime_30d' => $mon['uptime_30d'] ?? null,
                    'cert_days' => $mon['cert_days'] ?? null,
                    'domain_expiry' => $domExp[$name] ?? null,
                ];
            }

            usort($rows, fn ($a, $b) => strcmp($a['domain'], $b['domain']));

            return $rows;
        });
    }
}
