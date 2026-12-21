<?php

namespace App\Services;

use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

class CoolifyClient
{
    /** @return array<int,array> configured Coolify instances (key, base, token) from OPS_COOLIFY */
    public function instances(): array
    {
        return config('ops.coolify', []);
    }

    protected function req(array $instance)
    {
        return Http::withToken($instance['token'])
            ->acceptJson()
            ->baseUrl(rtrim($instance['base'], '/').'/api/v1');
    }

    /** Applications deployed on a Coolify instance. */
    public function applications(array $instance): array
    {
        return $this->req($instance)->get('/applications')->throw()->json() ?: [];
    }

    public function services(array $instance): array
    {
        return $this->req($instance)->get('/services')->throw()->json() ?: [];
    }

    /**
     * Applications and services for an instance, fetched in a single concurrent pool
     * (two round-trips in parallel instead of one after the other).
     *
     * @return array{applications:array,services:array}
     */
    public function appsAndServices(array $instance): array
    {
        $base = rtrim($instance['base'], '/').'/api/v1';

        $responses = Http::pool(fn (Pool $pool) => [
            $pool->as('applications')->withToken($instance['token'])->acceptJson()->get($base.'/applications'),
            $pool->as('services')->withToken($instance['token'])->acceptJson()->get($base.'/services'),
        ]);

        $out = [];
        foreach (['applications', 'services'] as $key) {
            $r = $responses[$key];
            // A failed request comes back as the thrown exception, not a Response.
            if ($r instanceof \Throwable) {
                throw $r;
            }
            $out[$key] = $r->throw()->json() ?: [];
        }

        return $out;
    }

    public function servers(array $instance): array
    {
        return $this->req($instance)->get('/servers')->throw()->json() ?: [];
    }

    public function deploy(array $instance, string $applicationUuid): array
    {
        return $this->req($instance)->post('/deploy', ['uuid' => $applicationUuid])->throw()->json() ?: [];
    }
}
