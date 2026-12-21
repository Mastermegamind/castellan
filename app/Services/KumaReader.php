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
        $cmd = $this->command($sql);
        $ssh = $this->kumaSsh();

        if ($ssh === null) {
            $p = Process::fromShellCommandline($cmd);
            $p->setTimeout($timeout);
            $p->run();
            $out = $p->getOutput();
        } else {
            $out = $this->ssh->run($ssh, $cmd, $timeout)['out'];
        }

        return $this->decode($out);
    }

    /** The `docker exec … sqlite3` shell command for a query (host-agnostic). */
    protected function command(string $sql): string
    {
        $k = config('ops.kuma');

        return sprintf('docker exec %s sqlite3 -json %s %s',
            escapeshellarg($k['container']),
            escapeshellarg($k['db']),
            escapeshellarg($sql),
        );
    }

    /** The SSH target for the Kuma host, or null when it runs locally. */
    protected function kumaSsh(): ?string
    {
        $ssh = config('ops.kuma')['ssh'] ?? null;

        return (empty($ssh) || $ssh === 'local') ? null : $ssh;
    }

    /** Decode the JSON output of a `sqlite3 -json` command. */
    protected function decode(string $out): array
    {
        $out = trim($out);

        return $out === '' ? [] : (json_decode($out, true) ?: []);
    }

    /** Per-monitor: name, status, cert days/valid-to, 30-day uptime %. */
    public function monitors(): array
    {
        return $this->query($this->monitorsSql());
    }

    /** @return string the SQL behind monitors(), shared with siteIndexSpecs(). */
    protected function monitorsSql(): string
    {
        return "SELECT m.name AS name, m.url AS url, "
            ."(SELECT h.status FROM heartbeat h WHERE h.monitor_id=m.id ORDER BY h.time DESC LIMIT 1) AS status, "
            ."json_extract(t.info_json,'\$.certInfo.daysRemaining') AS cert_days, "
            ."json_extract(t.info_json,'\$.certInfo.validTo') AS cert_valid_to, "
            ."(SELECT ROUND(100.0*SUM(s.up)/NULLIF(SUM(s.up)+SUM(s.down),0),2) FROM stat_daily s "
            ."WHERE s.monitor_id=m.id AND s.timestamp>=strftime('%s','now','-30 days')) AS uptime_30d "
            ."FROM monitor m LEFT JOIN monitor_tls_info t ON t.monitor_id=m.id "
            ."WHERE m.active=1 ORDER BY m.name;";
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

    /**
     * Index used to annotate the Sites page: monitor status/uptime/cert keyed by
     * host, plus domain-registration expiry dates. Each source is guarded so one
     * failing query still returns what the other produced.
     *
     * @return array{byHost:array<string,array{status:?int,uptime_30d:mixed,cert_days:mixed}>,domExp:array<string,string>}
     */
    public function siteIndex(): array
    {
        return $this->assembleSiteIndex($this->monitors(), $this->domains());
    }

    /**
     * The commands to fetch siteIndex() inputs, so a caller can run them
     * concurrently (and alongside other work) and feed the raw outputs back
     * through siteIndexFromOutputs().
     *
     * @return array{monitors:array{ssh:?string,command:string},domains:array{ssh:?string,command:string}}
     */
    public function siteIndexSpecs(): array
    {
        $ssh = $this->kumaSsh();

        return [
            'monitors' => ['ssh' => $ssh, 'command' => $this->command($this->monitorsSql())],
            'domains' => ['ssh' => $ssh, 'command' => $this->command($this->domainsSql())],
        ];
    }

    /** Build the site index from the raw JSON outputs of the siteIndexSpecs() commands. */
    public function siteIndexFromOutputs(string $monitorsOut, string $domainsOut): array
    {
        return $this->assembleSiteIndex($this->decode($monitorsOut), $this->decode($domainsOut));
    }

    /**
     * Shape the monitor + domain rows into the Sites-page index. Each source is
     * guarded so a malformed row from one still returns what the other produced.
     *
     * @return array{byHost:array<string,array{status:?int,uptime_30d:mixed,cert_days:mixed}>,domExp:array<string,string>}
     */
    protected function assembleSiteIndex(array $monitors, array $domains): array
    {
        $byHost = [];
        $domExp = [];

        try {
            foreach ($monitors as $m) {
                $host = $m['url'] ? (parse_url($m['url'], PHP_URL_HOST) ?: '') : '';
                if ($host !== '') {
                    $byHost[$host] = [
                        'status' => isset($m['status']) ? (int) $m['status'] : null,
                        'uptime_30d' => $m['uptime_30d'] ?? null,
                        'cert_days' => $m['cert_days'] ?? null,
                    ];
                }
            }
        } catch (\Throwable $e) {
        }

        try {
            foreach ($domains as $d) {
                if (preg_match('/^\d{4}-\d\d-\d\d/', (string) ($d['expiry'] ?? ''))) {
                    $domExp[$d['domain']] = $d['expiry'];
                }
            }
        } catch (\Throwable $e) {
        }

        return ['byHost' => $byHost, 'domExp' => $domExp];
    }

    /** Domain-registration (WHOIS) expiry that Kuma tracks. */
    public function domains(): array
    {
        return $this->query($this->domainsSql());
    }

    /** @return string the SQL behind domains(), shared with siteIndexSpecs(). */
    protected function domainsSql(): string
    {
        return 'SELECT domain, expiry, last_check FROM domain_expiry ORDER BY expiry ASC;';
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
