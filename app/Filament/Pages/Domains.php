<?php

namespace App\Filament\Pages;

use App\Services\CloudflareClient;
use App\Services\DomainMap;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Domains extends Page
{
    protected string $view = 'filament.pages.domains';

    public array $rows = [];

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-globe-alt';
    }

    public static function getNavigationLabel(): string
    {
        return 'Domains';
    }

    public function getTitle(): string
    {
        return 'Domains & hosting';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        $this->rows = app(DomainMap::class)->rows($fresh);
    }

    public function refreshDomains(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }

    public function setSsl(string $zoneId, string $mode): void
    {
        if (! in_array($mode, ['off', 'flexible', 'full', 'strict'], true)) {
            return;
        }

        try {
            app(CloudflareClient::class)->setSslMode($zoneId, $mode);
            Notification::make()->title("Cloudflare SSL set to “{$mode}”")->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to set SSL mode')->body($e->getMessage())->danger()->send();
        }

        $this->load(true);
    }
}
