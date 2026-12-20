<?php

namespace App\Filament\Pages;

use App\Services\KumaReader;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;

class Monitors extends Page
{
    protected string $view = 'filament.pages.monitors';

    public array $rows = [];

    public int $up = 0;

    public int $down = 0;

    public ?string $error = null;

    #[Url]
    public string $search = '';

    /** all|up|down */
    #[Url]
    public string $status = 'all';

    protected static ?int $navigationSort = 2;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-signal';
    }

    public static function getNavigationLabel(): string
    {
        return 'Monitors';
    }

    public function getTitle(): string
    {
        return 'Uptime monitors';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        if ($fresh) {
            Cache::forget('ops.monitors');
        }

        try {
            $this->rows = Cache::remember('ops.monitors', 60, fn () => $this->build());
            $this->up = count(array_filter($this->rows, fn ($r) => $r['status'] === 1));
            $this->down = count(array_filter($this->rows, fn ($r) => $r['status'] !== 1));
            $this->error = null;
        } catch (\Throwable $e) {
            $this->rows = [];
            $this->error = $e->getMessage();
        }
    }

    protected function build(): array
    {
        $kuma = app(KumaReader::class);
        $monitors = $kuma->monitors();

        // domain => registration expiry (skip Kuma's "Invalid Date" rows)
        $domExp = [];
        foreach ($kuma->domains() as $d) {
            if (preg_match('/^\d{4}-\d\d-\d\d/', (string) ($d['expiry'] ?? ''))) {
                $domExp[$d['domain']] = $d['expiry'];
            }
        }

        $rows = [];
        foreach ($monitors as $m) {
            $host = $m['url'] ? (parse_url($m['url'], PHP_URL_HOST) ?: '') : '';

            $rows[] = [
                'name' => $m['name'] ?? '—',
                'url' => $m['url'] ?? null,
                'host' => $host,
                'status' => isset($m['status']) ? (int) $m['status'] : null,
                'uptime_30d' => $m['uptime_30d'] ?? null,
                'cert_days' => $m['cert_days'] ?? null,
                'cert_valid_to' => $m['cert_valid_to'] ?? null,
                'domain_expiry' => $this->matchDomainExpiry($host, $domExp),
            ];
        }

        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /** Longest registered domain that the monitor host matches. */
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

    /** Rows after the search box and status filter are applied. */
    public function filteredRows(): array
    {
        $needle = trim(mb_strtolower($this->search));

        return array_values(array_filter($this->rows, function ($r) use ($needle) {
            if ($this->status === 'up' && $r['status'] !== 1) {
                return false;
            }
            if ($this->status === 'down' && $r['status'] === 1) {
                return false;
            }
            if ($needle !== '') {
                $hay = mb_strtolower(($r['name'] ?? '').' '.($r['host'] ?? '').' '.($r['url'] ?? ''));
                if (! str_contains($hay, $needle)) {
                    return false;
                }
            }

            return true;
        }));
    }

    public function refreshMonitors(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }
}
