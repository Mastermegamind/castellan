<x-filament-panels::page>
    <div class="flex items-center justify-between">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Where each Cloudflare domain is hosted, its SSL mode, and (from Uptime Kuma) uptime, TLS-cert and
            domain-registration expiry. Changing the SSL mode writes to Cloudflare immediately.
        </p>
        <x-filament::button wire:click="refreshDomains" icon="heroicon-m-arrow-path" color="gray" size="sm">
            Refresh
        </x-filament::button>
    </div>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    <th class="px-4 py-3">Domain</th>
                    <th class="px-4 py-3">Hosted on</th>
                    <th class="px-4 py-3">Origin IP</th>
                    <th class="px-4 py-3">Cloudflare SSL</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Uptime 30d</th>
                    <th class="px-4 py-3">Cert</th>
                    <th class="px-4 py-3">Domain expires</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($rows as $r)
                    <tr wire:key="dom-{{ $r['zone_id'] }}">
                        <td class="px-4 py-3 font-medium text-gray-950 dark:text-white">{{ $r['domain'] }}</td>
                        <td class="px-4 py-3">
                            <x-filament::badge :color="$r['host'] === 'external' ? 'warning' : ($r['host'] === '—' ? 'gray' : 'primary')">
                                {{ $r['host'] }}
                            </x-filament::badge>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $r['origin'] ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <select
                                wire:change="setSsl('{{ $r['zone_id'] }}', $event.target.value)"
                                wire:confirm="Change Cloudflare SSL mode for {{ $r['domain'] }}?"
                                class="rounded-lg border-gray-300 bg-white py-1 pl-2 pr-7 text-xs dark:border-white/10 dark:bg-white/5">
                                @foreach (['off','flexible','full','strict'] as $mode)
                                    <option value="{{ $mode }}" @selected($r['ssl'] === $mode)>{{ $mode }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="px-4 py-3">
                            @php($st = $r['status'])
                            @if ($st === 1)
                                <x-filament::badge color="success">up</x-filament::badge>
                            @elseif ($st === null)
                                <span class="text-xs text-gray-400">—</span>
                            @else
                                <x-filament::badge color="danger">down</x-filament::badge>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $r['uptime_30d'] !== null ? $r['uptime_30d'].'%' : '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($r['cert_days'] !== null)
                                <span @class(['font-medium', 'text-danger-600' => $r['cert_days'] <= 21, 'text-gray-600 dark:text-gray-300' => $r['cert_days'] > 21])>
                                    {{ $r['cert_days'] }}d
                                </span>
                            @else — @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                            {{ $r['domain_expiry'] ? \Illuminate\Support\Str::of($r['domain_expiry'])->before(' ') : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-500">No zones (check Cloudflare credentials).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="text-xs text-gray-400">
        Uptime / cert / domain-expiry come from Uptime Kuma over SSH; they appear blank until the panel can reach
        Kuma (works once deployed on the Kuma host, or with the panel SSH key authorized).
    </p>
</x-filament-panels::page>
