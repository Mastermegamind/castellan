<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class CloudflareClient
{
    protected function req()
    {
        $c = config('ops.cloudflare');

        return Http::withHeaders([
            'X-Auth-Email' => $c['email'],
            'X-Auth-Key' => $c['api_key'],
        ])->baseUrl('https://api.cloudflare.com/client/v4');
    }

    /** @return array<int,array> all zones in the account */
    public function zones(): array
    {
        $out = [];
        $page = 1;
        do {
            $r = $this->req()->get('/zones', ['per_page' => 50, 'page' => $page])->throw()->json();
            $out = array_merge($out, $r['result'] ?? []);
            $total = $r['result_info']['total_pages'] ?? 1;
            $page++;
        } while ($page <= $total);

        return $out;
    }

    public function sslMode(string $zoneId): ?string
    {
        return $this->req()->get("/zones/{$zoneId}/settings/ssl")->json('result.value');
    }

    public function setSslMode(string $zoneId, string $mode): array
    {
        // $mode = off|flexible|full|strict
        return $this->req()->patch("/zones/{$zoneId}/settings/ssl", ['value' => $mode])->throw()->json();
    }

    /** @return array<int,array> */
    public function dns(string $zoneId): array
    {
        return $this->req()->get("/zones/{$zoneId}/dns_records", ['per_page' => 200])->throw()->json('result', []);
    }

    public function createDns(string $zoneId, array $data): array
    {
        // $data = ['type'=>'A','name'=>'sub','content'=>'1.2.3.4','proxied'=>true,'ttl'=>1]
        return $this->req()->post("/zones/{$zoneId}/dns_records", $data)->throw()->json('result', []);
    }

    public function updateDns(string $zoneId, string $recordId, array $data): array
    {
        return $this->req()->put("/zones/{$zoneId}/dns_records/{$recordId}", $data)->throw()->json('result', []);
    }

    public function deleteDns(string $zoneId, string $recordId): bool
    {
        return (bool) $this->req()->delete("/zones/{$zoneId}/dns_records/{$recordId}")->throw()->json('success');
    }

    public function purgeCache(string $zoneId): bool
    {
        return (bool) $this->req()->post("/zones/{$zoneId}/purge_cache", ['purge_everything' => true])->throw()->json('success');
    }

    /** The apex origin IP (first proxied/unproxied A record for the zone root). */
    public function originIp(string $zoneId, string $zoneName): ?string
    {
        foreach ($this->dns($zoneId) as $r) {
            if ($r['type'] === 'A' && in_array($r['name'], [$zoneName, 'www.'.$zoneName], true)) {
                return $r['content'];
            }
        }

        return null;
    }
}
