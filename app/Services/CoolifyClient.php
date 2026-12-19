<?php

namespace App\Services;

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

    public function servers(array $instance): array
    {
        return $this->req($instance)->get('/servers')->throw()->json() ?: [];
    }

    public function deploy(array $instance, string $applicationUuid): array
    {
        return $this->req($instance)->post('/deploy', ['uuid' => $applicationUuid])->throw()->json() ?: [];
    }
}
