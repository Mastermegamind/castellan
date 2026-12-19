<?php

namespace App\Console\Commands;

use App\Services\CloudflareClient;
use App\Services\ContaboClient;
use App\Services\KumaReader;
use Illuminate\Console\Command;

class OpsStatus extends Command
{
    protected $signature = 'ops:status';

    protected $description = 'Quick infra snapshot: Contabo VPS, Cloudflare zones, Uptime Kuma';

    public function handle(ContaboClient $contabo, CloudflareClient $cf, KumaReader $kuma): int
    {
        $this->info('== Contabo VPS ==');
        foreach ($contabo->instances() as $i) {
            $this->line(sprintf('  %-10s %-14s %-9s %s',
                $i['displayName'] ?? '?',
                $i['ipConfig']['v4']['ip'] ?? '?',
                $i['status'] ?? '?',
                $i['productName'] ?? '',
            ));
        }

        $this->info('== Cloudflare zones ==');
        $zones = $cf->zones();
        $this->line('  '.count($zones).' zones: '.implode(', ', array_map(fn ($z) => $z['name'], $zones)));

        $this->info('== Uptime Kuma ==');
        $s = $kuma->summary();
        $this->line("  {$s['up']}/{$s['total']} up");
        foreach ($s['not_up'] as $m) {
            $this->line('  NOT UP: '.$m['name'].' (status '.$m['status'].')');
        }

        return self::SUCCESS;
    }
}
