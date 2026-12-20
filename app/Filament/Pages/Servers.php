<?php

namespace App\Filament\Pages;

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
                return collect(app(ContaboClient::class)->instances())
                    ->map(fn ($i) => [
                        'id' => $i['instanceId'],
                        'name' => $i['displayName'] ?: ($i['name'] ?? '-'),
                        'ip' => data_get($i, 'ipConfig.v4.ip', '-'),
                        'status' => $i['status'] ?? '-',
                        'product' => $i['productName'] ?? '',
                        'region' => $i['regionName'] ?? ($i['region'] ?? ''),
                    ])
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
