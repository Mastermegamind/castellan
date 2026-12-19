<?php

namespace App\Console\Commands;

use App\Models\Bill;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class BillingRemind extends Command
{
    protected $signature = 'billing:remind {--days=7}';

    protected $description = 'Telegram reminder for bills due soon or overdue';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        Bill::all()->each->refreshStatus();

        $soon = Bill::where('status', '!=', 'paid')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', now()->addDays($days))
            ->orderBy('due_date')
            ->get();

        if ($soon->isEmpty()) {
            $this->info('Nothing due within '.$days.' days.');

            return self::SUCCESS;
        }

        $lines = $soon->map(fn (Bill $b) => sprintf('• %s — %s %s (%s) due %s [%s]',
            $b->name, $b->currency, $b->amount, $b->cycle,
            optional($b->due_date)->toDateString(), $b->status,
        ));

        $msg = "[Castellan billing] due within {$days}d / overdue:\n".$lines->implode("\n");
        $this->line($msg);

        $c = config('ops.telegram');
        if ($c['bot_token'] ?? null) {
            Http::asForm()->post("https://api.telegram.org/bot{$c['bot_token']}/sendMessage", [
                'chat_id' => $c['chat_id'],
                'text' => $msg,
            ]);
        }

        return self::SUCCESS;
    }
}
