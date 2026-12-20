<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Monitors;
use App\Services\CloudflareClient;
use App\Services\ContaboClient;
use App\Services\KumaReader;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;

class InfraOverview extends BaseWidget
{
    protected ?string $pollingInterval = '60s';

    protected function getStats(): array
    {
        $d = Cache::remember('ops.overview', 60, function () {
            $out = ['vps_total' => 0, 'vps_running' => 0, 'zones' => 0, 'up' => 0, 'kuma_total' => 0, 'down' => []];

            try {
                $vps = app(ContaboClient::class)->instances();
                $out['vps_total'] = count($vps);
                $out['vps_running'] = count(array_filter($vps, fn ($i) => ($i['status'] ?? '') === 'running'));
            } catch (\Throwable $e) {
                $out['vps_err'] = $e->getMessage();
            }

            try {
                $out['zones'] = count(app(CloudflareClient::class)->zones());
            } catch (\Throwable $e) {
                $out['zones_err'] = $e->getMessage();
            }

            try {
                $s = app(KumaReader::class)->summary();
                $out['up'] = $s['up'];
                $out['kuma_total'] = $s['total'];
                $out['down'] = array_map(fn ($m) => $m['name'], $s['not_up']);
            } catch (\Throwable $e) {
                $out['kuma_err'] = $e->getMessage();
            }

            return $out;
        });

        $sitesStat = Stat::make('Sites up (Uptime Kuma)', "{$d['up']} / {$d['kuma_total']}")
            ->description($d['down'] ? 'Down: '.implode(', ', $d['down']) : 'All monitors up')
            ->color($d['down'] ? 'danger' : 'success')
            ->descriptionIcon($d['down'] ? 'heroicon-m-exclamation-triangle' : 'heroicon-m-check-circle')
            ->url($d['down'] ? Monitors::getUrl(['status' => 'down']) : Monitors::getUrl());

        return [
            Stat::make('VPS running', "{$d['vps_running']} / {$d['vps_total']}")
                ->description('Contabo — udechimarvellous')
                ->color($d['vps_running'] === $d['vps_total'] ? 'success' : 'warning')
                ->descriptionIcon('heroicon-m-server-stack'),

            Stat::make('Cloudflare zones', (string) $d['zones'])
                ->description('udechimarvellous account')
                ->descriptionIcon('heroicon-m-globe-alt'),

            $sitesStat,
        ];
    }
}
