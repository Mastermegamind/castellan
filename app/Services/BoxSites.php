<?php

namespace App\Services;

/**
 * Reads the sites/apps hosted on each managed box, branching on its panel kind:
 *   - coolify            → Coolify API (applications + services)
 *   - virtualmin/webmin  → virtualmin CLI over SSH (virtual servers)
 */
class BoxSites
{
    public function __construct(
        protected CoolifyClient $coolify,
        protected VirtualminClient $virtualmin,
    ) {}

    /** @return array<int,array> one entry per box in OPS_BOXES */
    public function all(): array
    {
        return array_map(fn ($box) => $this->forBox($box), config('ops.boxes', []));
    }

    /**
     * @return array{key:string,name:string,kind:string,ip:?string,sites:array,error:?string}
     */
    public function forBox(array $box): array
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
                $base['sites'] = $this->virtualminSites($box);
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

        $sites = [];

        foreach ($this->coolify->applications($instance) as $app) {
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

        foreach ($this->coolify->services($instance) as $svc) {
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

    /** Virtualmin virtual servers for the box, over SSH, with disk usage + features. */
    protected function virtualminSites(array $box): array
    {
        $ssh = $box['ssh'] ?? null;
        if (! $ssh) {
            throw new \RuntimeException('No SSH target configured for this box.');
        }

        $sites = array_map(fn ($d) => [
            'name' => $d['name'],
            'url' => 'https://'.$d['name'],
            'status' => null,
            'type' => $d['is_sub'] ? 'sub-domain' : 'domain',
            'description' => $d['description'],
            'quota' => $d['quota'],
            'quota_used' => $d['quota_used'],
            'features' => $d['features'],
        ], $this->virtualmin->domainsDetailed($ssh));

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
