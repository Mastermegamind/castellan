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
