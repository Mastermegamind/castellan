<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class KumaReader
{
    public function __construct(protected SshRunner $ssh) {}

    /** Run a query against Kuma's SQLite (JSON output) and decode. Local docker exec
     *  when on the Kuma host (KUMA_SSH empty or "local"), otherwise over SSH. */
    protected function query(string $sql, int $timeout = 60): array
    {
        $k = config('ops.kuma');
        $cmd = sprintf('docker exec %s sqlite3 -json %s %s',
            escapeshellarg($k['container']),
            escapeshellarg($k['db']),
            escapeshellarg($sql),
        );

        $ssh = $k['ssh'] ?? null;
        if (empty($ssh) || $ssh === 'local') {
            $p = Process::fromShellCommandline($cmd);
            $p->setTimeout($timeout);
            $p->run();
            $out = $p->getOutput();
        } else {
            $out = $this->ssh->run($ssh, $cmd, $timeout)['out'];
        }

        $out = trim($out);
        if ($out === '') {
            return [];
        }

        return json_decode($out, true) ?: [];
    }

    /** Per-monitor: name, status, cert days/valid-to, 30-day uptime %. */
    public function monitors(): array
    {
        return $this->query(
            "SELECT m.name AS name, m.url AS url, "
            ."(SELECT h.status FROM heartbeat h WHERE h.monitor_id=m.id ORDER BY h.time DESC LIMIT 1) AS status, "
            ."json_extract(t.info_json,'\$.certInfo.daysRemaining') AS cert_days, "
            ."json_extract(t.info_json,'\$.certInfo.validTo') AS cert_valid_to, "
            ."(SELECT ROUND(100.0*SUM(s.up)/NULLIF(SUM(s.up)+SUM(s.down),0),2) FROM stat_daily s "
            ."WHERE s.monitor_id=m.id AND s.timestamp>=strftime('%s','now','-30 days')) AS uptime_30d "
            ."FROM monitor m LEFT JOIN monitor_tls_info t ON t.monitor_id=m.id "
            ."WHERE m.active=1 ORDER BY m.name;"
        );
    }

    /** Lightweight per-monitor TLS-cert info (no uptime aggregation — fast, for digests). */
    public function certs(): array
    {
        return $this->query(
            "SELECT m.name AS name, m.url AS url, "
            ."json_extract(t.info_json,'\$.certInfo.daysRemaining') AS cert_days, "
            ."json_extract(t.info_json,'\$.certInfo.validTo') AS cert_valid_to "
            ."FROM monitor m LEFT JOIN monitor_tls_info t ON t.monitor_id=m.id "
            ."WHERE m.active=1 ORDER BY m.name;",
            30,
        );
    }

    /** Domain-registration (WHOIS) expiry that Kuma tracks. */
    public function domains(): array
    {
        return $this->query(
            "SELECT domain, expiry, last_check FROM domain_expiry ORDER BY expiry ASC;"
        );
    }

    /** @return array<int,array{name:string,status:int}> latest status per monitor */
    public function statuses(): array
    {
        return array_map(fn ($m) => [
            'name' => $m['name'],
            'status' => (int) ($m['status'] ?? -1),
        ], $this->monitors());
    }

    /** @return array{up:int,down:int,total:int,not_up:array<int,array>} */
    public function summary(): array
    {
        $rows = $this->statuses();
        $up = array_filter($rows, fn ($r) => $r['status'] === 1);
        $notUp = array_values(array_filter($rows, fn ($r) => $r['status'] !== 1));

        return [
            'up' => count($up),
            'down' => count($notUp),
            'total' => count($rows),
            'not_up' => $notUp,
        ];
    }
}
