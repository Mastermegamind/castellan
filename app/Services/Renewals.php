<?php

namespace App\Services;

/**
 * Upcoming renewals pulled from Uptime Kuma: TLS certificates (by days remaining)
 * and domain registrations (by WHOIS expiry date).
 */
class Renewals
{
    public function __construct(protected KumaReader $kuma) {}

    /**
     * @return array{certs:array<int,array>,domains:array<int,array>}
     *         Items within $days; soonest first. Certs use Kuma's daysRemaining,
     *         domains use the WHOIS expiry date.
     */
    public function upcoming(int $days = 60): array
    {
        $certs = [];
        foreach ($this->kuma->monitors() as $m) {
            $d = $m['cert_days'] ?? null;
            if ($d !== null && (int) $d <= $days) {
                $certs[] = [
                    'name' => $m['name'] ?? '—',
                    'host' => $m['url'] ? (parse_url($m['url'], PHP_URL_HOST) ?: '') : '',
                    'days' => (int) $d,
                    'valid_to' => $m['cert_valid_to'] ?? null,
                ];
            }
        }
        usort($certs, fn ($a, $b) => $a['days'] <=> $b['days']);

        $domains = [];
        $today = new \DateTimeImmutable('today');
        foreach ($this->kuma->domains() as $row) {
            $expiry = (string) ($row['expiry'] ?? '');
            if (! preg_match('/^\d{4}-\d\d-\d\d/', $expiry)) {
                continue; // Kuma's "Invalid Date" for unparsable ccTLD WHOIS
            }
            try {
                $date = new \DateTimeImmutable(substr($expiry, 0, 10));
            } catch (\Throwable $e) {
                continue;
            }
            $left = (int) $today->diff($date)->format('%r%a');
            if ($left <= $days) {
                $domains[] = [
                    'domain' => $row['domain'],
                    'expiry' => substr($expiry, 0, 10),
                    'days' => $left,
                ];
            }
        }
        usort($domains, fn ($a, $b) => $a['days'] <=> $b['days']);

        return ['certs' => $certs, 'domains' => $domains];
    }

    /** A compact Markdown digest for Telegram. */
    public function digest(int $days = 30): string
    {
        $data = $this->upcoming($days);
        $lines = ["*Castellan renewals* — next {$days} days"];

        if ($data['domains']) {
            $lines[] = '';
            $lines[] = '*Domains*';
            foreach ($data['domains'] as $d) {
                $lines[] = "• {$d['domain']} — {$d['expiry']} ({$d['days']}d)";
            }
        }

        if ($data['certs']) {
            $lines[] = '';
            $lines[] = '*TLS certs*';
            foreach ($data['certs'] as $c) {
                $lines[] = "• {$c['name']} — {$c['days']}d";
            }
        }

        if (! $data['domains'] && ! $data['certs']) {
            $lines[] = '';
            $lines[] = '✅ Nothing expiring.';
        }

        return implode("\n", $lines);
    }
}
