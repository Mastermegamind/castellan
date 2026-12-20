<?php

namespace App\Console\Commands;

use App\Services\Renewals;
use App\Services\TelegramClient;
use Illuminate\Console\Command;

class OpsRenewals extends Command
{
    protected $signature = 'ops:renewals {--days=30 : Expiry window in days} {--notify : Send the digest to Telegram}';

    protected $description = 'List TLS certs and domains expiring within N days; optionally send a Telegram digest.';

    public function handle(Renewals $renewals, TelegramClient $telegram): int
    {
        $days = (int) $this->option('days') ?: 30;
        $data = $renewals->upcoming($days);

        $this->info("== Domains expiring ≤ {$days}d ==");
        foreach ($data['domains'] as $d) {
            $this->line(sprintf('  %-28s %s (%dd)', $d['domain'], $d['expiry'], $d['days']));
        }
        if (! $data['domains']) {
            $this->line('  none');
        }

        $this->info("== TLS certs expiring ≤ {$days}d ==");
        foreach ($data['certs'] as $c) {
            $this->line(sprintf('  %-28s %dd', $c['name'], $c['days']));
        }
        if (! $data['certs']) {
            $this->line('  none');
        }

        if ($this->option('notify')) {
            if (! $telegram->configured()) {
                $this->warn('Telegram not configured (TELEGRAM_BOT_TOKEN / TELEGRAM_CHAT_ID); nothing sent.');

                return self::FAILURE;
            }

            if ($telegram->send($renewals->digest($days))) {
                $this->info('Digest sent to Telegram.');
            } else {
                $this->error('Telegram send failed.');

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
