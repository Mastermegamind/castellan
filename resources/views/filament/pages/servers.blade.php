<x-filament-panels::page>
    <div class="flex items-center justify-between">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Live from the Contabo API. Power + snapshot actions apply to the real VM &mdash; confirm carefully.
        </p>
        <x-filament::button wire:click="refreshServers" icon="heroicon-m-arrow-path" color="gray" size="sm">
            Refresh
        </x-filament::button>
    </div>

    @if ($error)
        <div class="rounded-xl bg-danger-50 p-4 text-sm text-danger-700 ring-1 ring-danger-200 dark:bg-danger-400/10 dark:text-danger-400">
            Contabo API error: {{ $error }}
        </div>
    @endif

    <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
        <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
            <thead class="bg-gray-50 dark:bg-white/5">
                <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                    <th class="px-4 py-3">Server</th>
                    <th class="px-4 py-3">IP</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Specs</th>
                    <th class="px-4 py-3">Plan</th>
                    <th class="px-4 py-3">Renewal</th>
                    <th class="px-4 py-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($servers as $s)
                    <tr wire:key="srv-{{ $s['id'] }}">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-950 dark:text-white">{{ $s['name'] }}</div>
                            <div class="text-xs text-gray-500">{{ $s['datacenter'] ?: $s['region'] }} &middot; #{{ $s['id'] }}</div>
                        </td>
                        <td class="px-4 py-3 font-mono text-xs">{{ $s['ip'] }}</td>
                        <td class="px-4 py-3">
                            <x-filament::badge :color="$s['status'] === 'running' ? 'success' : ($s['status'] === 'stopped' ? 'danger' : 'warning')">
                                {{ $s['status'] }}
                            </x-filament::badge>
                        </td>
                        <td class="px-4 py-3 text-xs text-gray-600 dark:text-gray-300 whitespace-nowrap">
                            @if ($s['cpu'])
                                {{ $s['cpu'] }} vCPU · {{ $s['ram_gb'] }} GB · {{ $s['disk_gb'] }} GB
                            @else — @endif
                        </td>
                        <td class="px-4 py-3 text-gray-500">{{ $s['product'] }}</td>
                        <td class="px-4 py-3 text-xs whitespace-nowrap">
                            @if ($s['bill_due'])
                                <span @class(['font-medium', 'text-danger-600' => $s['bill_status'] === 'overdue', 'text-gray-600 dark:text-gray-300' => $s['bill_status'] !== 'overdue'])>
                                    {{ $s['bill_due'] }}
                                </span>
                                @if ($s['bill_status'] === 'overdue')
                                    <x-filament::badge color="danger" size="xs">overdue</x-filament::badge>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-1">
                                <x-filament::button size="xs" color="success" icon="heroicon-m-play"
                                    wire:click="power({{ $s['id'] }}, 'start')"
                                    wire:confirm="Start {{ $s['name'] }}?">Start</x-filament::button>

                                <x-filament::button size="xs" color="warning" icon="heroicon-m-arrow-path"
                                    wire:click="power({{ $s['id'] }}, 'restart')"
                                    wire:confirm="Restart {{ $s['name'] }}? This reboots the live server.">Restart</x-filament::button>

                                <x-filament::button size="xs" color="danger" icon="heroicon-m-stop"
                                    wire:click="power({{ $s['id'] }}, 'stop')"
                                    wire:confirm="STOP {{ $s['name'] }}? This powers off the live server.">Stop</x-filament::button>

                                <x-filament::button size="xs" color="info" icon="heroicon-m-camera"
                                    wire:click="snapshot({{ $s['id'] }})"
                                    wire:confirm="Create a snapshot of {{ $s['name'] }} now?">Snapshot</x-filament::button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-6 text-center text-gray-500">
                            No servers returned. Check the Contabo credentials in <code>.env</code>.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament-panels::page>
