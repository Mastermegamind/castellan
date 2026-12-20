<?php

namespace App\Filament\Pages;

use App\Services\CloudflareClient;
use App\Services\DomainMap;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

class Domains extends Page
{
    protected string $view = 'filament.pages.domains';

    public array $rows = [];

    /** DNS-record panel state (for the currently opened zone). */
    public ?string $dnsZone = null;

    public ?string $dnsZoneName = null;

    public array $dnsRecords = [];

    public ?string $dnsError = null;

    /** Zone-level extras for the open zone. */
    public ?string $alwaysHttps = null;

    public ?string $devMode = null;

    public array $zoneAnalytics = [];

    /** New-record form. */
    public array $newRecord = [
        'type' => 'A',
        'name' => '',
        'content' => '',
        'ttl' => 1,
        'proxied' => true,
        'priority' => 10,
    ];

    /** Inline-edit state. */
    public ?string $editingId = null;

    public array $editRecord = [];

    public const TYPES = ['A', 'AAAA', 'CNAME', 'TXT', 'MX', 'NS', 'CAA'];

    public const PROXIABLE = ['A', 'AAAA', 'CNAME'];

    protected static ?int $navigationSort = 1;

    public static function getNavigationIcon(): string|\BackedEnum|null
    {
        return 'heroicon-o-globe-alt';
    }

    public static function getNavigationLabel(): string
    {
        return 'Domains';
    }

    public function getTitle(): string
    {
        return 'Domains & hosting';
    }

    public function mount(): void
    {
        $this->load();
    }

    public function load(bool $fresh = false): void
    {
        $this->rows = app(DomainMap::class)->rows($fresh);
    }

    public function refreshDomains(): void
    {
        $this->load(true);
        Notification::make()->title('Refreshed')->success()->send();
    }

    public function setSsl(string $zoneId, string $mode): void
    {
        if (! in_array($mode, ['off', 'flexible', 'full', 'strict'], true)) {
            return;
        }

        try {
            app(CloudflareClient::class)->setSslMode($zoneId, $mode);
            Notification::make()->title("Cloudflare SSL set to “{$mode}”")->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to set SSL mode')->body($e->getMessage())->danger()->send();
        }

        $this->load(true);
    }

    public function purge(string $zoneId, string $domain): void
    {
        try {
            app(CloudflareClient::class)->purgeCache($zoneId);
            Notification::make()->title("Cache purged for {$domain}")->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Cache purge failed')->body($e->getMessage())->danger()->send();
        }
    }

    // --- DNS records -------------------------------------------------------

    public function openDns(string $zoneId, string $domain): void
    {
        $this->dnsZone = $zoneId;
        $this->dnsZoneName = $domain;
        $this->editingId = null;
        $this->resetNewRecord();
        $this->loadDnsRecords();
        $this->loadZoneExtras();
    }

    protected function loadZoneExtras(): void
    {
        $cf = app(CloudflareClient::class);
        try {
            $this->alwaysHttps = $cf->getSetting($this->dnsZone, 'always_use_https');
            $this->devMode = $cf->getSetting($this->dnsZone, 'development_mode');
        } catch (\Throwable $e) {
            $this->alwaysHttps = null;
            $this->devMode = null;
        }
        $this->zoneAnalytics = $cf->analytics($this->dnsZone);
    }

    /** Flip a boolean zone setting (always_use_https | development_mode). */
    public function toggleSetting(string $setting): void
    {
        if (! in_array($setting, ['always_use_https', 'development_mode'], true) || $this->dnsZone === null) {
            return;
        }

        $current = $setting === 'always_use_https' ? $this->alwaysHttps : $this->devMode;
        $next = $current === 'on' ? 'off' : 'on';

        try {
            app(CloudflareClient::class)->setSetting($this->dnsZone, $setting, $next);
            $setting === 'always_use_https' ? $this->alwaysHttps = $next : $this->devMode = $next;
            Notification::make()->title(str_replace('_', ' ', $setting)." → {$next}")->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to change setting')->body($e->getMessage())->danger()->send();
        }
    }

    /** One-click proxy on/off for a single record. */
    public function toggleProxied(string $recordId): void
    {
        $rec = collect($this->dnsRecords)->firstWhere('id', $recordId);
        if (! $rec || ! in_array($rec['type'], self::PROXIABLE, true) || $this->dnsZone === null) {
            return;
        }

        try {
            app(CloudflareClient::class)->updateDns($this->dnsZone, $recordId, [
                'type' => $rec['type'],
                'name' => $rec['name'],
                'content' => $rec['content'],
                'ttl' => (int) $rec['ttl'] ?: 1,
                'proxied' => ! $rec['proxied'],
            ]);
            $this->loadDnsRecords();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to toggle proxy')->body($e->getMessage())->danger()->send();
        }
    }

    /** Boxes (from OPS_BOXES) usable as DNS targets: key, name, IP. */
    public function boxTargets(): array
    {
        return collect(config('ops.boxes'))
            ->map(function ($b) {
                preg_match('/@([\d.]+)/', $b['ssh'] ?? '', $m);

                return ['key' => $b['key'] ?? '', 'name' => $b['name'] ?? ($b['key'] ?? ''), 'ip' => $m[1] ?? null];
            })
            ->filter(fn ($b) => $b['ip'] !== null)
            ->values()
            ->all();
    }

    /** Point the zone apex and www at a box's IP (proxied A records), creating or updating as needed. */
    public function pointToBox(string $boxKey): void
    {
        if ($this->dnsZone === null) {
            return;
        }

        $box = collect($this->boxTargets())->firstWhere('key', $boxKey);
        if (! $box) {
            Notification::make()->title('Unknown box')->danger()->send();

            return;
        }

        $ip = $box['ip'];
        $zone = $this->dnsZoneName;
        $cf = app(CloudflareClient::class);

        try {
            $existing = collect($cf->dns($this->dnsZone));
            foreach ([$zone, 'www.'.$zone] as $name) {
                $rec = $existing->first(fn ($r) => $r['type'] === 'A' && $r['name'] === $name);
                $payload = ['type' => 'A', 'name' => $name, 'content' => $ip, 'ttl' => 1, 'proxied' => true];

                $rec ? $cf->updateDns($this->dnsZone, $rec['id'], $payload)
                     : $cf->createDns($this->dnsZone, $payload);
            }

            Notification::make()->title("{$zone} now points at {$box['name']} ({$ip})")->success()->send();
            $this->loadDnsRecords();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to repoint domain')->body($e->getMessage())->danger()->send();
        }
    }

    public function closeDns(): void
    {
        $this->dnsZone = null;
        $this->dnsZoneName = null;
        $this->dnsRecords = [];
        $this->dnsError = null;
        $this->editingId = null;
    }

    protected function resetNewRecord(): void
    {
        $this->newRecord = [
            'type' => 'A',
            'name' => '',
            'content' => '',
            'ttl' => 1,
            'proxied' => true,
            'priority' => 10,
        ];
    }

    protected function loadDnsRecords(): void
    {
        $this->dnsError = null;

        try {
            $records = app(CloudflareClient::class)->dns($this->dnsZone);
            $this->dnsRecords = collect($records)
                ->map(fn ($r) => [
                    'id' => $r['id'],
                    'type' => $r['type'],
                    'name' => $r['name'],
                    'content' => $r['content'],
                    'ttl' => $r['ttl'],
                    'proxied' => (bool) ($r['proxied'] ?? false),
                    'proxiable' => (bool) ($r['proxiable'] ?? false),
                    'priority' => $r['priority'] ?? null,
                ])
                ->sortBy([['type', 'asc'], ['name', 'asc']])
                ->values()
                ->all();
        } catch (\Throwable $e) {
            $this->dnsRecords = [];
            $this->dnsError = $e->getMessage();
        }
    }

    public function createDnsRecord(): void
    {
        if ($this->dnsZone === null) {
            return;
        }

        $r = $this->newRecord;
        $type = $r['type'];
        $name = trim((string) $r['name']);
        $content = trim((string) $r['content']);

        if (! in_array($type, self::TYPES, true) || $name === '' || $content === '') {
            Notification::make()->title('Type, name and content are required')->danger()->send();

            return;
        }

        $payload = [
            'type' => $type,
            'name' => $name,
            'content' => $content,
            'ttl' => (int) $r['ttl'] ?: 1,
        ];

        if (in_array($type, self::PROXIABLE, true)) {
            $payload['proxied'] = (bool) $r['proxied'];
        }
        if ($type === 'MX') {
            $payload['priority'] = (int) $r['priority'];
        }

        try {
            app(CloudflareClient::class)->createDns($this->dnsZone, $payload);
            Notification::make()->title("Added {$type} record {$name}")->success()->send();
            $this->resetNewRecord();
            $this->loadDnsRecords();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to add record')->body($e->getMessage())->danger()->send();
        }
    }

    public function startEdit(string $recordId): void
    {
        $rec = collect($this->dnsRecords)->firstWhere('id', $recordId);
        if (! $rec) {
            return;
        }

        $this->editingId = $recordId;
        $this->editRecord = [
            'type' => $rec['type'],
            'name' => $rec['name'],
            'content' => $rec['content'],
            'ttl' => $rec['ttl'],
            'proxied' => $rec['proxied'],
            'priority' => $rec['priority'] ?? 10,
        ];
    }

    public function cancelEdit(): void
    {
        $this->editingId = null;
        $this->editRecord = [];
    }

    public function saveEdit(): void
    {
        if ($this->dnsZone === null || $this->editingId === null) {
            return;
        }

        $r = $this->editRecord;
        $content = trim((string) ($r['content'] ?? ''));
        if ($content === '') {
            Notification::make()->title('Content is required')->danger()->send();

            return;
        }

        $payload = [
            'type' => $r['type'],
            'name' => $r['name'],
            'content' => $content,
            'ttl' => (int) $r['ttl'] ?: 1,
        ];

        if (in_array($r['type'], self::PROXIABLE, true)) {
            $payload['proxied'] = (bool) $r['proxied'];
        }
        if ($r['type'] === 'MX') {
            $payload['priority'] = (int) $r['priority'];
        }

        try {
            app(CloudflareClient::class)->updateDns($this->dnsZone, $this->editingId, $payload);
            Notification::make()->title('Record updated')->success()->send();
            $this->cancelEdit();
            $this->loadDnsRecords();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to update record')->body($e->getMessage())->danger()->send();
        }
    }

    public function deleteDnsRecord(string $recordId): void
    {
        if ($this->dnsZone === null) {
            return;
        }

        try {
            app(CloudflareClient::class)->deleteDns($this->dnsZone, $recordId);
            Notification::make()->title('Record deleted')->success()->send();
            if ($this->editingId === $recordId) {
                $this->cancelEdit();
            }
            $this->loadDnsRecords();
        } catch (\Throwable $e) {
            Notification::make()->title('Failed to delete record')->body($e->getMessage())->danger()->send();
        }
    }
}
