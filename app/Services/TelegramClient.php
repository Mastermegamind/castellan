<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class TelegramClient
{
    /** Whether a bot token and chat id are configured. */
    public function configured(): bool
    {
        $c = config('ops.telegram');

        return ! empty($c['bot_token']) && ! empty($c['chat_id']);
    }

    /** Send a Markdown message to the configured chat. Returns true on success. */
    public function send(string $text): bool
    {
        if (! $this->configured()) {
            return false;
        }

        $c = config('ops.telegram');

        $r = Http::asForm()->post("https://api.telegram.org/bot{$c['bot_token']}/sendMessage", [
            'chat_id' => $c['chat_id'],
            'text' => $text,
            'parse_mode' => 'Markdown',
            'disable_web_page_preview' => true,
        ]);

        return $r->successful() && (bool) $r->json('ok');
    }
}
