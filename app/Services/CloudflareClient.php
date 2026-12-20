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

    /** Read a zone setting's value (e.g. always_use_https, development_mode). */
    public function getSetting(string $zoneId, string $setting): mixed
    {
        return $this->req()->get("/zones/{$zoneId}/settings/{$setting}")->json('result.value');
    }

    /** Set a zone setting's value ('on'|'off'|…). */
    public function setSetting(string $zoneId, string $setting, string $value): array
    {
        return $this->req()->patch("/zones/{$zoneId}/settings/{$setting}", ['value' => $value])->throw()->json();
    }

    /** Last 24h traffic for a zone via GraphQL: requests, cached, threats. Null fields on failure. */
    public function analytics(string $zoneId): array
    {
        $query = 'query($zone:String!,$since:String!){viewer{zones(filter:{zoneTag:$zone}){'
            .'httpRequests1dGroups(limit:7,filter:{date_geq:$since}){'
            .'sum{requests cachedRequests threats}}}}}';

        try {
            $r = $this->req()->post('/graphql', [
                'query' => $query,
                'variables' => ['zone' => $zoneId, 'since' => now()->subDay()->toDateString()],
            ])->json('data.viewer.zones.0.httpRequests1dGroups', []);

            $requests = $cached = $threats = 0;
            foreach ($r ?? [] as $g) {
                $requests += (int) data_get($g, 'sum.requests', 0);
                $cached += (int) data_get($g, 'sum.cachedRequests', 0);
                $threats += (int) data_get($g, 'sum.threats', 0);
            }

            return [
                'requests' => $requests,
                'cached' => $cached,
                'threats' => $threats,
                'cached_pct' => $requests > 0 ? round(100 * $cached / $requests) : null,
            ];
        } catch (\Throwable $e) {
            return ['requests' => null, 'cached' => null, 'threats' => null, 'cached_pct' => null];
        }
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
