<x-filament-panels::page>
    <div class="flex items-center justify-between">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Sites hosted on each managed VPS — read live from the box's control panel
            (<span class="font-medium">Coolify</span> via API, <span class="font-medium">Virtualmin/Webmin</span> over SSH).
        </p>
        <x-filament::button wire:click="refreshSites" icon="heroicon-m-arrow-path" color="gray" size="sm">
            Refresh
        </x-filament::button>
    </div>

    @php($coolifyHelper = fn ($s) => \Illuminate\Support\Str::of((string) $s)->before(':'))

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($boxes as $box)
            <div class="overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                wire:key="box-{{ $box['key'] }}">
                <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-white/5">
                    <div>
                        <div class="font-semibold text-gray-950 dark:text-white">{{ $box['name'] }}</div>
                        <div class="text-xs text-gray-500 font-mono">{{ $box['ip'] ?? '—' }}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-filament::badge :color="$box['kind'] === 'coolify' ? 'info' : 'primary'">
                            {{ $box['kind'] === 'coolify' ? 'Coolify' : 'Virtualmin' }}
                        </x-filament::badge>
                        @if (! $box['error'])
                            <span class="text-xs text-gray-500">{{ count($box['sites']) }} sites</span>
                        @endif
                    </div>
                </div>

                @if ($box['error'])
                    <div class="px-4 py-4 text-sm text-gray-500 dark:text-gray-400">
                        <x-filament::badge color="gray" icon="heroicon-m-exclamation-circle">unavailable</x-filament::badge>
                        <span class="ml-2">{{ $box['error'] }}</span>
                    </div>
                @else
                    <table class="w-full divide-y divide-gray-100 text-sm dark:divide-white/5">
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @forelse ($box['sites'] as $site)
                                <tr wire:key="site-{{ $box['key'] }}-{{ $loop->index }}">
                                    <td class="px-4 py-2.5 align-top">
                                        <div class="font-medium text-gray-900 dark:text-gray-100">{{ $site['name'] }}</div>
                                        @if (! empty($site['url']))
                                            <a href="{{ $site['url'] }}" target="_blank" rel="noopener"
                                                class="text-xs text-gray-500 hover:text-primary-600 hover:underline break-all">{{ $site['url'] }}</a>
                                        @endif
                                        <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-0.5 text-xs text-gray-400">
                                            @if (! empty($site['quota_used']))
                                                <span>disk {{ $site['quota_used'] }}@if(! empty($site['quota']) && $site['quota'] !== 'Unlimited') / {{ $site['quota'] }}@endif</span>
                                            @endif
                                            @if (! empty($site['features']))
                                                <span class="inline-flex gap-1">
                                                    @foreach (array_intersect(['web','ssl','mail','mysql','dns'], $site['features']) as $f)
                                                        <span class="rounded bg-gray-100 px-1 text-[10px] uppercase text-gray-500 dark:bg-white/10">{{ $f }}</span>
                                                    @endforeach
                                                </span>
                                            @endif
                                            @if (! empty($site['git']))
                                                <span class="inline-flex items-center gap-1">
                                                    <x-filament::icon icon="heroicon-m-code-bracket" class="h-3 w-3" />
                                                    @if (! empty($site['git_url']))
                                                        <a href="{{ $site['git_url'] }}" target="_blank" rel="noopener" class="hover:text-primary-600 hover:underline">{{ $site['git'] }}</a>
                                                    @else
                                                        {{ $site['git'] }}
                                                    @endif
                                                </span>
                                            @endif
                                            @if (! empty($site['restart_type']) && $site['restart_type'] === 'crash')
                                                <span class="text-danger-500">last restart: crash</span>
                                            @endif
                                            @if ($site['uptime_30d'] ?? null)
                                                <span>uptime {{ $site['uptime_30d'] }}%</span>
                                            @endif
                                            @if (($site['cert_days'] ?? null) !== null)
                                                <span @class(['text-danger-500' => $site['cert_days'] <= 21, 'text-warning-500' => $site['cert_days'] > 21 && $site['cert_days'] <= 45])>cert {{ $site['cert_days'] }}d</span>
                                            @endif
                                            @if ($site['domain_expiry'] ?? null)
                                                <span>domain {{ \Illuminate\Support\Str::of($site['domain_expiry'])->before(' ') }}</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="px-4 py-2.5 whitespace-nowrap text-right align-top">
                                        <div class="flex items-center justify-end gap-1">
                                            @if (($site['kuma_status'] ?? null) === 1)
                                                <x-filament::badge color="success">up</x-filament::badge>
                                            @elseif (($site['kuma_status'] ?? null) !== null)
                                                <x-filament::badge color="danger">down</x-filament::badge>
                                            @endif
                                            @if (! empty($site['status']))
                                                @php($state = (string) $coolifyHelper($site['status']))
                                                <x-filament::badge :color="\Illuminate\Support\Str::contains($state, 'running') ? 'success' : ($state === 'exited' || \Illuminate\Support\Str::contains($state, 'stopped') ? 'danger' : 'gray')">
                                                    {{ $state }}
                                                </x-filament::badge>
                                            @endif
                                            @if (($site['type'] ?? null) === 'application' && ! empty($site['uuid']))
                                                <x-filament::button size="xs" color="gray" icon="heroicon-m-rocket-launch"
                                                    wire:click="redeploy('{{ $box['key'] }}', '{{ $site['uuid'] }}')"
                                                    wire:confirm="Trigger a redeploy of {{ $site['name'] }}?">
                                                    Redeploy
                                                </x-filament::button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="px-4 py-4 text-center text-gray-500">No sites found.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach

        @if (empty($boxes))
            <div class="rounded-xl bg-white p-6 text-center text-sm text-gray-500 ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                No boxes configured. Define them in <code>OPS_BOXES</code>.
            </div>
        @endif
    </div>

    <p class="text-xs text-gray-400">
        Coolify boxes need an API token in <code>OPS_COOLIFY</code> (matched to the box by <code>key</code>);
        Virtualmin boxes are read with <code>virtualmin list-domains</code> over the panel's SSH key.
    </p>
</x-filament-panels::page>
