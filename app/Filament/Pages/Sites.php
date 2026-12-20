<?php

namespace App\Filament\Pages;

use App\Services\BoxSites;
use App\Services\CoolifyClient;
use App\Services\KumaReader;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class Sites extends Page
{
    protected string $view = 'filament.pages.sites';

    public array $boxes = [];

    protected static ?int $navigationSort = 4;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-square-3-stack-3d';
    }

    public static function getNavigationLabel(): string
    {
        return 'Sites';
    }

    public function getTitle(): string
    {
        return 'Sites per box';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        if ($fresh) {
            Cache::forget('ops.boxsites');
            Cache::forget('ops.sites.kuma');
        }

        $boxes = Cache::remember('ops.boxsites', 120, fn () => app(BoxSites::class)->all());
        $this->boxes = $this->enrichWithKuma($boxes);
    }

    /** Annotate each site with its Uptime Kuma status / uptime / cert / domain-expiry, matched by host. */
    protected function enrichWithKuma(array $boxes): array
    {
        $index = Cache::remember('ops.sites.kuma', 60, function () {
            $kuma = app(KumaReader::class);
            $byHost = [];
            $domExp = [];

            try {
                foreach ($kuma->monitors() as $m) {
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
                foreach ($kuma->domains() as $d) {
                    if (preg_match('/^\d{4}-\d\d-\d\d/', (string) ($d['expiry'] ?? ''))) {
                        $domExp[$d['domain']] = $d['expiry'];
                    }
                }
            } catch (\Throwable $e) {
            }

            return ['byHost' => $byHost, 'domExp' => $domExp];
        });

        foreach ($boxes as &$box) {
            foreach ($box['sites'] as &$site) {
                $host = ! empty($site['url']) ? (parse_url($site['url'], PHP_URL_HOST) ?: '') : '';
                $mon = $index['byHost'][$host] ?? null;
                $site['kuma_status'] = $mon['status'] ?? null;
                $site['uptime_30d'] = $mon['uptime_30d'] ?? null;
                $site['cert_days'] = $mon['cert_days'] ?? null;
                $site['domain_expiry'] = $this->matchDomainExpiry($host, $index['domExp']);
            }
            unset($site);
        }
        unset($box);

        return $boxes;
    }

    protected function matchDomainExpiry(string $host, array $domExp): ?string
    {
        $best = null;
        $bestLen = -1;
        foreach ($domExp as $domain => $expiry) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                if (strlen($domain) > $bestLen) {
                    $best = $expiry;
                    $bestLen = strlen($domain);
                }
            }
        }

        return $best;
    }

    public function refreshSites(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }

    /** Trigger a Coolify redeploy for one application on the box matching $boxKey. */
    public function redeploy(string $boxKey, string $uuid): void
    {
        $instance = collect(app(CoolifyClient::class)->instances())->firstWhere('key', $boxKey);

        if (! $instance) {
            Notification::make()->title('No Coolify API token for this box')->danger()->send();

            return;
        }

        try {
            app(CoolifyClient::class)->deploy($instance, $uuid);
            Notification::make()->title('Redeploy triggered')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Redeploy failed')->body($e->getMessage())->danger()->send();
        }
    }
}
