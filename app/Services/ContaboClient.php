<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ContaboClient
{
    protected string $api = 'https://api.contabo.com/v1';
    protected string $auth = 'https://auth.contabo.com/auth/realms/contabo/protocol/openid-connect/token';

    public function token(): string
    {
        return Cache::remember('contabo.token', 240, function () {
            $c = config('ops.contabo');

            return Http::asForm()->post($this->auth, [
                'client_id' => $c['client_id'],
                'client_secret' => $c['client_secret'],
                'username' => $c['user'],
                'password' => $c['password'],
                'grant_type' => 'password',
            ])->throw()->json('access_token');
        });
    }

    protected function req()
    {
        return Http::withToken($this->token())
            ->withHeaders(['x-request-id' => (string) Str::uuid()])
            ->baseUrl($this->api);
    }

    /** @return array<int,array> */
    public function instances(): array
    {
        return $this->req()->get('/compute/instances', ['size' => 100])->throw()->json('data', []);
    }

    public function instance(int $id): array
    {
        return $this->req()->get("/compute/instances/{$id}")->throw()->json('data.0', []);
    }

    /** $action = start|stop|restart|shutdown */
    public function action(int $id, string $action): array
    {
        return $this->req()->post("/compute/instances/{$id}/actions/{$action}")->throw()->json();
    }

    public function snapshots(int $id): array
    {
        return $this->req()->get("/compute/instances/{$id}/snapshots")->throw()->json('data', []);
    }

    public function createSnapshot(int $id, string $name, string $description = ''): array
    {
        return $this->req()->post("/compute/instances/{$id}/snapshots", [
            'name' => $name,
            'description' => $description,
        ])->throw()->json();
    }
}
