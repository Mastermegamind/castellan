<x-filament-panels::page>
    @php($shown = $this->filteredRows())
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 text-sm">
            <x-filament::badge color="success" icon="heroicon-m-check-circle">{{ $up }} up</x-filament::badge>
            @if ($down > 0)
                <x-filament::badge color="danger" icon="heroicon-m-exclamation-triangle">{{ $down }} down</x-filament::badge>
            @endif
            <span class="text-gray-500 dark:text-gray-400">· {{ count($rows) }} monitors from Uptime Kuma</span>
        </div>
        <div class="flex items-center gap-2">
            <select wire:model.live="status" class="rounded-lg border-gray-300 bg-white py-1.5 pl-2 pr-8 text-xs dark:border-white/10 dark:bg-white/5">
                <option value="all">All</option>
                <option value="up">Up only</option>
                <option value="down">Down only</option>
            </select>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Search name or host…"
                class="w-56 rounded-lg border-gray-300 bg-white py-1.5 px-3 text-xs dark:border-white/10 dark:bg-white/5" />
            <x-filament::button wire:click="refreshMonitors" icon="heroicon-m-arrow-path" color="gray" size="sm">
                Refresh
            </x-filament::button>
        </div>
    </div>

    @if ($error)
        <div class="rounded-xl bg-danger-50 p-4 text-sm text-danger-700 ring-1 ring-danger-200 dark:bg-danger-400/10 dark:text-danger-400">
            Could not read Uptime Kuma: {{ $error }}
        </div>
    @endif

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    <th class="px-4 py-3">Site</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Uptime 30d</th>
                    <th class="px-4 py-3">TLS cert</th>
                    <th class="px-4 py-3">Domain expires</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($shown as $r)
                    <tr wire:key="mon-{{ $loop->index }}">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-950 dark:text-white">{{ $r['name'] }}</div>
                            @if ($r['url'])
                                <a href="{{ $r['url'] }}" target="_blank" rel="noopener"
                                    class="text-xs text-gray-500 hover:text-primary-600 hover:underline">{{ $r['host'] ?: $r['url'] }}</a>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($r['status'] === 1)
                                <x-filament::badge color="success">up</x-filament::badge>
                            @elseif ($r['status'] === null)
                                <span class="text-xs text-gray-400">—</span>
                            @else
                                <x-filament::badge color="danger">down</x-filament::badge>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-700 dark:text-gray-300">
                            {{ $r['uptime_30d'] !== null ? $r['uptime_30d'].'%' : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @if ($r['cert_days'] !== null)
                                <span @class(['font-medium', 'text-danger-600' => $r['cert_days'] <= 21, 'text-warning-600' => $r['cert_days'] > 21 && $r['cert_days'] <= 45, 'text-gray-600 dark:text-gray-300' => $r['cert_days'] > 45])>
                                    {{ $r['cert_days'] }}d
                                </span>
                                @if ($r['cert_valid_to'])
                                    <span class="text-xs text-gray-400">· {{ \Illuminate\Support\Str::of($r['cert_valid_to'])->before('T') }}</span>
                                @endif
                            @else
                                <span class="text-xs text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600 dark:text-gray-300">
                            {{ $r['domain_expiry'] ? \Illuminate\Support\Str::of($r['domain_expiry'])->before(' ') : '—' }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-gray-500">
                            @if (count($rows) > 0)
                                No monitors match the current filter.
                            @else
                                No monitors returned from Uptime Kuma.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <p class="text-xs text-gray-400">
        Live from Uptime Kuma's database over SSH. Cert days turn
        <span class="text-warning-600">amber ≤ 45d</span> and <span class="text-danger-600">red ≤ 21d</span>.
    </p>
</x-filament-panels::page>
