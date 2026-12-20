<?php

namespace App\Filament\Pages;

use App\Models\Bill;
use App\Services\ContaboClient;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class Servers extends Page
{
    protected string $view = 'filament.pages.servers';

    public array $servers = [];

    public ?string $error = null;

    protected static ?int $navigationSort = 5;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-server-stack';
    }

    public static function getNavigationLabel(): string
    {
        return 'Servers';
    }

    public function getTitle(): string
    {
        return 'Servers (Contabo)';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        if ($fresh) {
            Cache::forget('ops.servers');
        }

        try {
            $this->servers = Cache::remember('ops.servers', 60, function () {
                // contabo_id => box_key, from OPS_BOXES
                $idToKey = collect(config('ops.boxes'))
                    ->filter(fn ($b) => ! empty($b['contabo_id']))
                    ->mapWithKeys(fn ($b) => [(int) $b['contabo_id'] => $b['key']])
                    ->all();

                // box_key => next VPS bill (soonest unpaid due date)
                $billByKey = Bill::query()
                    ->whereNotNull('box_key')
                    ->where(fn ($q) => $q->where('category', 'vps')->orWhere('provider', 'contabo'))
                    ->orderBy('due_date')
                    ->get()
                    ->groupBy('box_key');

                return collect(app(ContaboClient::class)->instances())
                    ->map(function ($i) use ($idToKey, $billByKey) {
                        $key = $idToKey[(int) ($i['instanceId'] ?? 0)] ?? null;
                        $bill = $key ? ($billByKey[$key] ?? collect())->first() : null;

                        return [
                            'id' => $i['instanceId'],
                            'name' => $i['displayName'] ?: ($i['name'] ?? '-'),
                            'ip' => data_get($i, 'ipConfig.v4.ip', '-'),
                            'status' => $i['status'] ?? '-',
                            'product' => $i['productName'] ?? '',
                            'region' => $i['regionName'] ?? ($i['region'] ?? ''),
                            'datacenter' => $i['dataCenter'] ?? '',
                            'cpu' => $i['cpuCores'] ?? null,
                            'ram_gb' => isset($i['ramMb']) ? round($i['ramMb'] / 1024) : null,
                            'disk_gb' => isset($i['diskMb']) ? round($i['diskMb'] / 1024) : null,
                            'box_key' => $key,
                            'bill_due' => $bill?->due_date?->toDateString(),
                            'bill_status' => $bill?->status,
                        ];
                    })
                    ->sortBy('name')
                    ->values()
                    ->all();
            });
            $this->error = null;
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        }
    }

    public function refreshServers(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }

    /** $action = start|stop|restart|shutdown */
    public function power(int $id, string $action): void
    {
        $allowed = ['start', 'stop', 'restart', 'shutdown'];
        if (! in_array($action, $allowed, true)) {
            return;
        }

        try {
            app(ContaboClient::class)->action($id, $action);
            Notification::make()
                ->title("Sent “{$action}” to server {$id}")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title("Power action failed")
                ->body($e->getMessage())
                ->danger()
                ->send();
        }

        $this->load(true);
    }

    public function snapshot(int $id): void
    {
        try {
            $name = 'ops-'.date('Ymd-His');
            app(ContaboClient::class)->createSnapshot($id, $name, 'Created from the ops control panel');
            Notification::make()
                ->title("Snapshot created")
                ->body("“{$name}” on server {$id}")
                ->success()
                ->send();
        } catch (\Throwable $e) {
            Notification::make()
                ->title("Snapshot failed")
                ->body($e->getMessage())
                ->danger()
                ->send();
        }
    }
}
