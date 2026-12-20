<x-filament-panels::page>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            TLS certificates and domain registrations expiring soon, from Uptime Kuma.
        </p>
        <div class="flex items-center gap-2">
            <select wire:model.live="window" class="rounded-lg border-gray-300 bg-white py-1.5 pl-2 pr-8 text-xs dark:border-white/10 dark:bg-white/5">
                <option value="30">Next 30 days</option>
                <option value="60">Next 60 days</option>
                <option value="90">Next 90 days</option>
            </select>
            <x-filament::button wire:click="sendDigest" icon="heroicon-m-paper-airplane" color="gray" size="sm"
                wire:confirm="Send the current renewals digest to Telegram now?">
                Send to Telegram
            </x-filament::button>
            <x-filament::button wire:click="refreshRenewals" icon="heroicon-m-arrow-path" color="gray" size="sm">
                Refresh
            </x-filament::button>
        </div>
    </div>

    @if ($error)
        <div class="rounded-xl bg-danger-50 p-4 text-sm text-danger-700 ring-1 ring-danger-200 dark:bg-danger-400/10 dark:text-danger-400">
            {{ $error }}
        </div>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        {{-- Domains --}}
        <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-white/5">
                <h3 class="font-semibold text-gray-950 dark:text-white">Domain registrations</h3>
                <x-filament::badge :color="count($domains) ? 'warning' : 'success'">{{ count($domains) }}</x-filament::badge>
            </div>
            <table class="w-full divide-y divide-gray-100 text-sm dark:divide-white/5">
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($domains as $d)
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900 dark:text-gray-100">{{ $d['domain'] }}</td>
                            <td class="px-4 py-2.5 text-gray-500">{{ $d['expiry'] }}</td>
                            <td class="px-4 py-2.5 text-right">
                                <span @class(['font-medium', 'text-danger-600' => $d['days'] <= 14, 'text-warning-600' => $d['days'] > 14 && $d['days'] <= 30, 'text-gray-600 dark:text-gray-300' => $d['days'] > 30])>
                                    {{ $d['days'] < 0 ? 'expired' : $d['days'].'d' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-6 text-center text-gray-500">None in this window.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Certs --}}
        <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-white/5">
                <h3 class="font-semibold text-gray-950 dark:text-white">TLS certificates</h3>
                <x-filament::badge :color="count($certs) ? 'warning' : 'success'">{{ count($certs) }}</x-filament::badge>
            </div>
            <table class="w-full divide-y divide-gray-100 text-sm dark:divide-white/5">
                <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                    @forelse ($certs as $c)
                        <tr>
                            <td class="px-4 py-2.5">
                                <div class="font-medium text-gray-900 dark:text-gray-100">{{ $c['name'] }}</div>
                                @if ($c['host'])
                                    <div class="text-xs text-gray-500">{{ $c['host'] }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-gray-500">
                                {{ $c['valid_to'] ? \Illuminate\Support\Str::of($c['valid_to'])->before('T') : '' }}
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                <span @class(['font-medium', 'text-danger-600' => $c['days'] <= 14, 'text-warning-600' => $c['days'] > 14 && $c['days'] <= 30, 'text-gray-600 dark:text-gray-300' => $c['days'] > 30])>
                                    {{ $c['days'] }}d
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-6 text-center text-gray-500">None in this window.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <p class="text-xs text-gray-400">
        Cert days and domain WHOIS expiry come from Uptime Kuma. “Send to Telegram” posts the current window as a digest;
        schedule it with <code>php artisan ops:renewals --days=30 --notify</code>.
    </p>
</x-filament-panels::page>
