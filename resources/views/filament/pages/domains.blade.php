<x-filament-panels::page>
    @php
        $ttlOptions = [1 => 'Auto', 60 => '1 min', 300 => '5 min', 1800 => '30 min', 3600 => '1 hour', 86400 => '1 day'];
        $ttlLabel = fn ($t) => $ttlOptions[(int) $t] ?? ($t . 's');
    @endphp

    <div class="flex items-center justify-between">
        <p class="text-sm text-gray-500 dark:text-gray-400">
            Where each Cloudflare domain is hosted, its SSL mode, and (from Uptime Kuma) uptime, TLS-cert and
            domain-registration expiry. SSL-mode, DNS-record and cache changes write to Cloudflare immediately.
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
                    <th class="px-4 py-3 text-right">DNS / Cache</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                @forelse ($rows as $r)
                    <tr wire:key="dom-{{ $r['zone_id'] }}" @class(['bg-primary-50/50 dark:bg-primary-400/5' => $dnsZone === $r['zone_id']])>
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
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1">
                                <x-filament::button size="xs" color="gray" icon="heroicon-m-list-bullet"
                                    wire:click="openDns('{{ $r['zone_id'] }}', '{{ $r['domain'] }}')">
                                    DNS
                                </x-filament::button>
                                <x-filament::button size="xs" color="warning" icon="heroicon-m-fire"
                                    wire:click="purge('{{ $r['zone_id'] }}', '{{ $r['domain'] }}')"
                                    wire:confirm="Purge the entire Cloudflare cache for {{ $r['domain'] }}?">
                                    Purge
                                </x-filament::button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="px-4 py-6 text-center text-gray-500">No zones (check Cloudflare credentials).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- DNS-record manager for the selected zone --}}
    @if ($dnsZone)
        <div class="rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" wire:key="dns-panel-{{ $dnsZone }}">
            <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3 dark:border-white/5">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                    DNS records — <span class="font-mono">{{ $dnsZoneName }}</span>
                </h3>
                <x-filament::button wire:click="closeDns" icon="heroicon-m-x-mark" color="gray" size="sm">
                    Close
                </x-filament::button>
            </div>

            {{-- Zone extras: HTTPS / dev-mode toggles, 24h analytics, point-to-box --}}
            <div class="flex flex-wrap items-center gap-x-5 gap-y-2 border-b border-gray-100 px-4 py-3 text-xs dark:border-white/5">
                <button type="button" wire:click="toggleSetting('always_use_https')" class="group inline-flex items-center gap-1.5">
                    <span @class(['h-4 w-7 rounded-full transition', 'bg-success-500' => $alwaysHttps === 'on', 'bg-gray-300 dark:bg-white/20' => $alwaysHttps !== 'on'])>
                        <span @class(['block h-3.5 w-3.5 translate-x-0.5 translate-y-[1px] rounded-full bg-white transition', 'translate-x-3' => $alwaysHttps === 'on'])></span>
                    </span>
                    <span class="text-gray-600 dark:text-gray-300">Always HTTPS</span>
                </button>

                <button type="button" wire:click="toggleSetting('development_mode')" class="group inline-flex items-center gap-1.5">
                    <span @class(['h-4 w-7 rounded-full transition', 'bg-warning-500' => $devMode === 'on', 'bg-gray-300 dark:bg-white/20' => $devMode !== 'on'])>
                        <span @class(['block h-3.5 w-3.5 translate-x-0.5 translate-y-[1px] rounded-full bg-white transition', 'translate-x-3' => $devMode === 'on'])></span>
                    </span>
                    <span class="text-gray-600 dark:text-gray-300">Dev mode</span>
                </button>

                @if (($zoneAnalytics['requests'] ?? null) !== null)
                    <span class="text-gray-500 dark:text-gray-400">
                        24h: <span class="font-medium text-gray-700 dark:text-gray-200">{{ number_format($zoneAnalytics['requests']) }}</span> req
                        · {{ $zoneAnalytics['cached_pct'] !== null ? $zoneAnalytics['cached_pct'].'% cached' : '—' }}
                        @if (($zoneAnalytics['threats'] ?? 0) > 0)
                            · <span class="text-danger-500">{{ number_format($zoneAnalytics['threats']) }} threats</span>
                        @endif
                    </span>
                @endif

                <div class="ml-auto flex items-center gap-2">
                    <span class="text-gray-500">Point apex + www at:</span>
                    @foreach ($this->boxTargets() as $box)
                        <x-filament::button size="xs" color="gray" icon="heroicon-m-arrow-right-circle"
                            wire:click="pointToBox('{{ $box['key'] }}')"
                            wire:confirm="Point {{ $dnsZoneName }} and www at {{ $box['name'] }} ({{ $box['ip'] }})? This rewrites the A records.">
                            {{ $box['name'] }}
                        </x-filament::button>
                    @endforeach
                </div>
            </div>

            @if ($dnsError)
                <div class="m-4 rounded-lg bg-danger-50 p-3 text-sm text-danger-700 ring-1 ring-danger-200 dark:bg-danger-400/10 dark:text-danger-400">
                    {{ $dnsError }}
                </div>
            @endif

            {{-- Add record --}}
            <div class="border-b border-gray-100 bg-gray-50 px-4 py-3 dark:border-white/5 dark:bg-white/5">
                <div class="flex flex-wrap items-end gap-2">
                    <div>
                        <label class="block text-xs text-gray-500">Type</label>
                        <select wire:model.live="newRecord.type" class="mt-1 rounded-lg border-gray-300 bg-white py-1.5 pl-2 pr-8 text-xs dark:border-white/10 dark:bg-white/5">
                            @foreach (\App\Filament\Pages\Domains::TYPES as $t)
                                <option value="{{ $t }}">{{ $t }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500">Name <span class="text-gray-400">(@ = root)</span></label>
                        <input type="text" wire:model="newRecord.name" placeholder="@ or sub"
                            class="mt-1 w-32 rounded-lg border-gray-300 bg-white py-1.5 px-2 text-xs dark:border-white/10 dark:bg-white/5" />
                    </div>
                    <div class="grow">
                        <label class="block text-xs text-gray-500">Content</label>
                        <input type="text" wire:model="newRecord.content" placeholder="1.2.3.4 / target / value"
                            class="mt-1 w-full min-w-40 rounded-lg border-gray-300 bg-white py-1.5 px-2 text-xs dark:border-white/10 dark:bg-white/5" />
                    </div>
                    @if ($newRecord['type'] === 'MX')
                        <div>
                            <label class="block text-xs text-gray-500">Priority</label>
                            <input type="number" wire:model="newRecord.priority" min="0"
                                class="mt-1 w-20 rounded-lg border-gray-300 bg-white py-1.5 px-2 text-xs dark:border-white/10 dark:bg-white/5" />
                        </div>
                    @endif
                    <div>
                        <label class="block text-xs text-gray-500">TTL</label>
                        <select wire:model="newRecord.ttl" class="mt-1 rounded-lg border-gray-300 bg-white py-1.5 pl-2 pr-8 text-xs dark:border-white/10 dark:bg-white/5">
                            @foreach ($ttlOptions as $v => $lbl)
                                <option value="{{ $v }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (in_array($newRecord['type'], \App\Filament\Pages\Domains::PROXIABLE, true))
                        <label class="flex items-center gap-1.5 pb-1.5 text-xs text-gray-600 dark:text-gray-300">
                            <input type="checkbox" wire:model="newRecord.proxied" class="rounded border-gray-300 text-primary-600 dark:border-white/10 dark:bg-white/5" />
                            Proxied
                        </label>
                    @endif
                    <x-filament::button size="sm" color="primary" icon="heroicon-m-plus" wire:click="createDnsRecord">
                        Add
                    </x-filament::button>
                </div>
            </div>

            {{-- Records --}}
            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr class="text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            <th class="px-4 py-2">Type</th>
                            <th class="px-4 py-2">Name</th>
                            <th class="px-4 py-2">Content</th>
                            <th class="px-4 py-2">TTL</th>
                            <th class="px-4 py-2">Proxy</th>
                            <th class="px-4 py-2 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @forelse ($dnsRecords as $rec)
                            <tr wire:key="rec-{{ $rec['id'] }}">
                                @if ($editingId === $rec['id'])
                                    <td class="px-4 py-2 font-mono text-xs text-gray-500">
                                        {{ $rec['type'] }}
                                        @if ($rec['type'] === 'MX')
                                            <input type="number" wire:model="editRecord.priority" min="0"
                                                class="ml-1 w-16 rounded border-gray-300 bg-white py-1 px-1 text-xs dark:border-white/10 dark:bg-white/5" />
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-500">{{ $rec['name'] }}</td>
                                    <td class="px-4 py-2">
                                        <input type="text" wire:model="editRecord.content"
                                            class="w-full min-w-40 rounded border-gray-300 bg-white py-1 px-2 text-xs dark:border-white/10 dark:bg-white/5" />
                                    </td>
                                    <td class="px-4 py-2">
                                        <select wire:model="editRecord.ttl" class="rounded border-gray-300 bg-white py-1 pl-1 pr-6 text-xs dark:border-white/10 dark:bg-white/5">
                                            @foreach ($ttlOptions as $v => $lbl)
                                                <option value="{{ $v }}">{{ $lbl }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="px-4 py-2">
                                        @if (in_array($rec['type'], \App\Filament\Pages\Domains::PROXIABLE, true))
                                            <input type="checkbox" wire:model="editRecord.proxied" class="rounded border-gray-300 text-primary-600 dark:border-white/10 dark:bg-white/5" />
                                        @else
                                            <span class="text-xs text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex justify-end gap-1">
                                            <x-filament::button size="xs" color="success" icon="heroicon-m-check" wire:click="saveEdit">Save</x-filament::button>
                                            <x-filament::button size="xs" color="gray" icon="heroicon-m-x-mark" wire:click="cancelEdit">Cancel</x-filament::button>
                                        </div>
                                    </td>
                                @else
                                    <td class="px-4 py-2 font-mono text-xs">
                                        {{ $rec['type'] }}
                                        @if ($rec['type'] === 'MX' && $rec['priority'] !== null)
                                            <span class="text-gray-400">({{ $rec['priority'] }})</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-700 dark:text-gray-300">{{ $rec['name'] }}</td>
                                    <td class="px-4 py-2 font-mono text-xs text-gray-600 dark:text-gray-300 break-all">{{ $rec['content'] }}</td>
                                    <td class="px-4 py-2 text-xs text-gray-500">{{ $ttlLabel($rec['ttl']) }}</td>
                                    <td class="px-4 py-2">
                                        @if ($rec['proxiable'])
                                            <button type="button" wire:click="toggleProxied('{{ $rec['id'] }}')" title="Toggle Cloudflare proxy">
                                                @if ($rec['proxied'])
                                                    <x-filament::badge color="warning" icon="heroicon-m-cloud">Proxied</x-filament::badge>
                                                @else
                                                    <x-filament::badge color="gray">DNS only</x-filament::badge>
                                                @endif
                                            </button>
                                        @else
                                            <span class="text-xs text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2">
                                        <div class="flex justify-end gap-1">
                                            <x-filament::button size="xs" color="gray" icon="heroicon-m-pencil-square" wire:click="startEdit('{{ $rec['id'] }}')">Edit</x-filament::button>
                                            <x-filament::button size="xs" color="danger" icon="heroicon-m-trash"
                                                wire:click="deleteDnsRecord('{{ $rec['id'] }}')"
                                                wire:confirm="Delete this {{ $rec['type'] }} record ({{ $rec['name'] }})?">Delete</x-filament::button>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-6 text-center text-gray-500">No DNS records.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <p class="text-xs text-gray-400">
        Uptime / cert / domain-expiry come from Uptime Kuma over SSH; they appear blank until the panel can reach
        Kuma (works once deployed on the Kuma host, or with the panel SSH key authorized).
    </p>
</x-filament-panels::page>
