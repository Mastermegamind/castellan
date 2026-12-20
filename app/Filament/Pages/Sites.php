<?php

namespace App\Filament\Pages;

use App\Services\BoxSites;
use App\Services\CoolifyClient;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;

class Sites extends Page
{
    protected string $view = 'filament.pages.sites';

    public array $boxes = [];

    protected static ?int $navigationSort = 3;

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
        }

        $this->boxes = Cache::remember('ops.boxsites', 120, fn () => app(BoxSites::class)->all());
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
