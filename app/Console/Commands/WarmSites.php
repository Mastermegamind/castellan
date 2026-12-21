<?php

namespace App\Console\Commands;

use App\Services\SitesData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WarmSites extends Command
{
    protected $signature = 'ops:warm-sites';

    protected $description = 'Rebuild the Sites-page caches (box sites + Kuma index) so visitors never trigger a cold SSH/HTTP fetch';

    public function handle(SitesData $sites): int
    {
        $start = microtime(true);

        $data = $sites->fetch();

        // TTLs comfortably exceed the once-a-minute schedule, so the caches never
        // lapse between runs. The Sites page reads these same keys.
        Cache::put('ops.boxsites', $data['boxes'], 300);
        Cache::put('ops.sites.kuma', $data['kuma'], 300);

        // Per-source timings, slowest first, so a straggler is obvious. Because the
        // reads overlap, total should track the single slowest source, not the sum.
        $timings = $data['timings'];
        uasort($timings, fn ($a, $b) => $b['seconds'] <=> $a['seconds']);

        $parts = [];
        foreach ($timings as $key => $t) {
            $parts[] = ! empty($t['cached'])
                ? sprintf('%s(%s) cached', $key, $t['kind'])
                : sprintf('%s(%s) %.1fs', $key, $t['kind'], $t['seconds']);
        }

        $summary = sprintf(
            'ops:warm-sites | %s | total %.1fs',
            $parts ? implode(', ', $parts) : 'nothing to fetch',
            microtime(true) - $start,
        );

        // Cron sends stdout to /dev/null, so the durable record is the app log.
        Log::info($summary);
        $this->info($summary);

        return self::SUCCESS;
    }
}
