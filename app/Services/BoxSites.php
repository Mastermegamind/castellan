<?php

namespace App\Services;

/**
 * Reads the sites/apps hosted on each managed box, branching on its panel kind:
 *   - coolify            → Coolify API (applications + services)
 *   - virtualmin/webmin  → virtualmin CLI over SSH (virtual servers)
 */
class BoxSites
{
    /** @var array<string,array{kind:string,seconds:float}> per-box fetch timings from the last all() call */
    protected array $timings = [];

    public function __construct(
        protected CoolifyClient $coolify,
        protected VirtualminClient $virtualmin,
        protected SshRunner $ssh,
    ) {}

    /** @return array<int,array> one entry per box in OPS_BOXES */
    public function all(): array
    {
        $boxes = array_values(config('ops.boxes', []));
        $this->timings = [];

        // Launch every Virtualmin SSH read concurrently — the dominant cost — so
        // the wall-clock time is the slowest box, not the sum of all of them.
        $jobs = [];
        foreach ($boxes as $i => $box) {
            if ($spec = $this->virtualminSpec($box)) {
                $jobs[$i] = ['target' => $spec['ssh'], 'command' => $spec['command']];
            }
        }
        $ssh = $jobs ? $this->ssh->runMany($jobs, 40) : [];

        $out = [];
        foreach ($boxes as $i => $box) {
            $key = $box['key'] ?? ('#'.$i);
            $kind = $box['kind'] ?? '?';

            $t0 = microtime(true);
            $out[$i] = $this->forBox($box, $ssh[$i] ?? null);

            // Virtualmin work happened concurrently in runMany, so report the SSH
            // command's own elapsed; everything else is timed here around forBox.
            $this->timings[$key] = [
                'kind' => $kind,
                'seconds' => $ssh[$i]['elapsed'] ?? round(microtime(true) - $t0, 2),
            ];
        }

        return $out;
    }

    /**
     * Per-box fetch timings from the most recent all() call, keyed by box key.
     *
     * @return array<string,array{kind:string,seconds:float}>
     */
    public function timings(): array
    {
        return $this->timings;
    }

    /**
     * The concurrent SSH spec for a Virtualmin/Webmin box, or null if the box is
     * not one of those or has no SSH target. Shared by all() and the orchestrator
     * so the command lives in one place.
     *
     * @return array{ssh:string,command:string}|null
     */
    public function virtualminSpec(array $box): ?array
    {
        if (in_array($box['kind'] ?? '', ['virtualmin', 'webmin'], true) && ! empty($box['ssh'])) {
            // --simple-multiline omits the slow per-domain "quota used" (disk-usage)
            // computation while keeping the same Key: Value format we parse. The
            // Sites grid only needs name/type/features/quota, not live disk usage.
            return ['ssh' => $box['ssh'], 'command' => 'virtualmin list-domains --simple-multiline'];
        }

        return null;
    }

    /**
     * @param  array{ok:bool,out:string,err:string,code:int|null}|null  $sshResult  pre-fetched SSH output for Virtualmin boxes
     * @return array{key:string,name:string,kind:string,ip:?string,sites:array,error:?string}
     */
    public function forBox(array $box, ?array $sshResult = null): array
    {
        $kind = $box['kind'] ?? '';
        $ip = null;
        if (preg_match('/@([\w.-]+)/', $box['ssh'] ?? '', $m)) {
            $ip = $m[1];
        }

        $base = [
            'key' => $box['key'] ?? '',
            'name' => $box['name'] ?? ($box['key'] ?? '—'),
            'kind' => $kind,
            'ip' => $ip,
            'sites' => [],
            'error' => null,
        ];

        try {
            if ($kind === 'coolify') {
                $base['sites'] = $this->coolifySites($box);
            } elseif (in_array($kind, ['virtualmin', 'webmin'], true)) {
                $base['sites'] = $this->virtualminSites($box, $sshResult);
            } else {
                $base['error'] = "Unknown panel kind “{$kind}”.";
            }
        } catch (\Throwable $e) {
            $base['error'] = $e->getMessage();
        }

        return $base;
    }

    /** Coolify applications + services for the box whose key matches an OPS_COOLIFY entry. */
    protected function coolifySites(array $box): array
    {
        $instance = collect($this->coolify->instances())
            ->firstWhere('key', $box['key'] ?? null);

        if (! $instance) {
            throw new \RuntimeException('No Coolify API token configured for this box (set OPS_COOLIFY).');
        }

        $data = $this->coolify->appsAndServices($instance);
        $sites = [];

        foreach ($data['applications'] as $app) {
            $repo = data_get($app, 'git_repository');
            $sites[] = [
                'name' => data_get($app, 'name', data_get($app, 'uuid', '—')),
                'url' => $this->firstFqdn(data_get($app, 'fqdn')),
                'status' => data_get($app, 'status'),
                'type' => 'application',
                'uuid' => data_get($app, 'uuid'),
                'git' => $repo ? $repo.'@'.data_get($app, 'git_branch', 'main') : null,
                'git_url' => $repo && str_contains((string) $repo, '/') ? 'https://github.com/'.$repo : null,
                'last_online' => data_get($app, 'last_online_at'),
                'restart_type' => data_get($app, 'last_restart_type'),
                'updated_at' => data_get($app, 'updated_at'),
            ];
        }

        foreach ($data['services'] as $svc) {
            $sites[] = [
                'name' => data_get($svc, 'name', data_get($svc, 'uuid', '—')),
                'url' => $this->firstFqdn(data_get($svc, 'fqdn')),
                'status' => data_get($svc, 'status'),
                'type' => 'service',
                'uuid' => data_get($svc, 'uuid'),
                'last_online' => data_get($svc, 'last_online_at'),
                'updated_at' => data_get($svc, 'updated_at'),
            ];
        }

        usort($sites, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $sites;
    }

    /**
     * Virtualmin virtual servers for the box, with disk usage + features, from the
     * SSH output already fetched by all(). Empty/failed output yields no sites.
     */
    protected function virtualminSites(array $box, ?array $sshResult): array
    {
        if (! ($box['ssh'] ?? null)) {
            throw new \RuntimeException('No SSH target configured for this box.');
        }

        $out = ($sshResult && $sshResult['ok']) ? $sshResult['out'] : '';

        $sites = array_map(fn ($d) => [
            'name' => $d['name'],
            'url' => 'https://'.$d['name'],
            'status' => null,
            'type' => $d['is_sub'] ? 'sub-domain' : 'domain',
            'description' => $d['description'],
            'quota' => $d['quota'],
            'quota_used' => $d['quota_used'],
            'features' => $d['features'],
        ], $this->virtualmin->parseDomainsDetailed($out));

        usort($sites, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $sites;
    }

    /** Coolify stores one or more domains in a comma-separated fqdn string. */
    protected function firstFqdn(?string $fqdn): ?string
    {
        if (! $fqdn) {
            return null;
        }

        $first = trim(explode(',', $fqdn)[0]);

        return $first !== '' ? $first : null;
    }
}
