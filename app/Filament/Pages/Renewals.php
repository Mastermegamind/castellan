<?php

namespace App\Filament\Pages;

use App\Services\Renewals as RenewalsService;
use App\Services\TelegramClient;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Url;

class Renewals extends Page
{
    protected string $view = 'filament.pages.renewals';

    protected static ?int $navigationSort = 3;

    public array $certs = [];

    public array $domains = [];

    public ?string $error = null;

    #[Url]
    public int $window = 60;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-calendar-days';
    }

    public static function getNavigationLabel(): string
    {
        return 'Renewals';
    }

    public function getTitle(): string
    {
        return 'Upcoming renewals';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function updatedWindow(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        $window = in_array($this->window, [30, 60, 90], true) ? $this->window : 60;
        $key = "ops.renewals.{$window}";

        if ($fresh) {
            Cache::forget($key);
        }

        try {
            $data = Cache::remember($key, 300, fn () => app(RenewalsService::class)->upcoming($window));
            $this->certs = $data['certs'];
            $this->domains = $data['domains'];
            $this->error = null;
        } catch (\Throwable $e) {
            $this->certs = [];
            $this->domains = [];
            $this->error = $e->getMessage();
        }
    }

    public function refreshRenewals(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }

    /** Send the current window's digest to Telegram on demand. */
    public function sendDigest(): void
    {
        $tg = app(TelegramClient::class);
        if (! $tg->configured()) {
            Notification::make()->title('Telegram not configured')
                ->body('Set TELEGRAM_BOT_TOKEN and TELEGRAM_CHAT_ID.')->warning()->send();

            return;
        }

        $ok = $tg->send(app(RenewalsService::class)->digest($this->window));

        $ok
            ? Notification::make()->title('Digest sent to Telegram')->success()->send()
            : Notification::make()->title('Telegram send failed')->danger()->send();
    }
}
