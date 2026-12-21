<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Fetches everything the Sites page needs with maximum overlap.
 *
 * Every SSH read — the stale Virtualmin boxes and both Kuma queries — is started
 * at once as independent OS processes. While they run, the Coolify boxes are
 * fetched over HTTP (that call blocks PHP, but the SSH children keep going).
 * Then the SSH results are collected. Wall-clock cost is therefore roughly the
 * single slowest read, not the sum of all of them.
 *
 * Virtualmin boxes are additionally cached per box: a domain list changes rarely
 * (vs. Coolify statuses / Kuma up-down), and listing it is a slow disk scan, so
 * each box is re-read at most once per VM_TTL. Most once-a-minute warm runs then
 * do only Coolify + Kuma and skip the expensive SSH entirely.
 */
class SitesData
{
    /** Seconds a Virtualmin box's domain list is reused before re-reading over SSH. */
    public const VM_TTL = 600;

    public function __construct(
        protected BoxSites $boxSites,
        protected KumaReader $kuma,
        protected SshRunner $ssh,
    ) {}

    /** Per-box cache key for a Virtualmin box's assembled result. */
    protected function vmCacheKey(string $boxKey): string
    {
        return 'ops.sites.vm.'.$boxKey;
    }

    /**
     * @return array{
     *     boxes: array<int,array>,
     *     kuma: array{byHost:array,domExp:array},
     *     timings: array<string,array{kind:string,seconds:float}>
     * }
     */
    public function fetch(): array
    {
        $boxes = array_values(config('ops.boxes', []));

        $built = [];
        $timings = [];

        // 1) Virtualmin boxes: serve still-fresh ones straight from their per-box
        //    cache and SSH only the stale ones. Kuma's two queries always run.
        $specs = [];
        foreach ($boxes as $i => $box) {
            if (! $this->boxSites->virtualminSpec($box)) {
                continue;
            }
            $key = $box['key'] ?? ('#'.$i);
            $cached = Cache::get($this->vmCacheKey($key));
            if ($cached !== null) {
                $built[$i] = $cached;
                $timings[$key] = ['kind' => $box['kind'] ?? 'virtualmin', 'seconds' => 0.0, 'cached' => true];
            } else {
                $specs['box:'.$i] = $this->boxSites->virtualminSpec($box);
            }
        }
        foreach ($this->kuma->siteIndexSpecs() as $name => $spec) {
            $specs['kuma:'.$name] = $spec;
        }
        $started = $specs ? $this->ssh->startMany($specs, 40) : [];

        // 2) While the SSH children run, fetch the Coolify boxes over HTTP.
        foreach ($boxes as $i => $box) {
            if (($box['kind'] ?? '') === 'coolify') {
                $t0 = microtime(true);
                $built[$i] = $this->boxSites->forBox($box, null);
                $timings[$box['key'] ?? ('#'.$i)] = [
                    'kind' => 'coolify',
                    'seconds' => round(microtime(true) - $t0, 2),
                ];
            }
        }

        // 3) Collect the SSH results.
        $results = $started ? $this->ssh->awaitMany($started) : [];

        // 4) Assemble the boxes we actually fetched over SSH, preserving order, and
        //    cache each successfully-read Virtualmin box for the next few runs.
        foreach ($boxes as $i => $box) {
            if (isset($built[$i])) {
                continue;
            }
            $key = $box['key'] ?? ('#'.$i);
            $r = $results['box:'.$i] ?? null;
            $box_result = $this->boxSites->forBox($box, $r);
            $built[$i] = $box_result;
            $timings[$key] = [
                'kind' => $box['kind'] ?? '?',
                'seconds' => $r['elapsed'] ?? 0.0,
            ];

            // Only cache a Virtualmin box when the SSH actually succeeded — never a
            // transient failure, or we'd serve an empty list for the whole TTL.
            if ($this->boxSites->virtualminSpec($box) && ! empty($r['ok'])) {
                Cache::put($this->vmCacheKey($key), $box_result, self::VM_TTL);
            }
        }
        ksort($built);

        // 5) Build the Kuma index from its two (now-complete) outputs.
        $kumaIndex = $this->kuma->siteIndexFromOutputs(
            $results['kuma:monitors']['out'] ?? '',
            $results['kuma:domains']['out'] ?? '',
        );
        $timings['kuma'] = [
            'kind' => 'kuma',
            'seconds' => round(max(
                $results['kuma:monitors']['elapsed'] ?? 0,
                $results['kuma:domains']['elapsed'] ?? 0,
            ), 2),
        ];

        return [
            'boxes' => array_values($built),
            'kuma' => $kumaIndex,
            'timings' => $timings,
        ];
    }
}
