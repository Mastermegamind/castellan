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

    /** @return array<int,array> */
    public function dns(string $zoneId): array
    {
        return $this->req()->get("/zones/{$zoneId}/dns_records", ['per_page' => 200])->throw()->json('result', []);
    }
}
