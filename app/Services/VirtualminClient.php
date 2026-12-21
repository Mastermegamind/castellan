<?php

namespace App\Services;

class VirtualminClient
{
    public function __construct(protected SshRunner $ssh) {}

    /** All virtual servers on a Virtualmin box (names), via the virtualmin CLI over SSH. */
    public function domains(string $boxSsh): array
    {
        $r = $this->ssh->run($boxSsh, 'virtualmin list-domains --name-only', 40);
        if (! $r['ok']) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode("\n", $r['out']))));
    }

    /**
     * All domains on a box with disk usage + features, from one `list-domains --multiline`.
     * Only safe fields are returned (never passwords or other secrets in the raw output).
     *
     * @return array<int,array{name:string,description:?string,username:?string,type:?string,features:array,quota:?string,quota_used:?string,is_sub:bool}>
     */
    public function domainsDetailed(string $boxSsh): array
    {
        $r = $this->ssh->run($boxSsh, 'virtualmin list-domains --multiline', 40);
        if (! $r['ok']) {
            return [];
        }

        return $this->parseDomainsDetailed($r['out']);
    }

    /**
     * Parse the raw output of `virtualmin list-domains --multiline`.
     *
     * Kept separate from the SSH call so the command can be fetched once
     * (e.g. concurrently with other boxes) and parsed here. Empty input → [].
     *
     * @return array<int,array{name:string,description:?string,username:?string,type:?string,features:array,quota:?string,quota_used:?string,is_sub:bool}>
     */
    public function parseDomainsDetailed(string $out): array
    {
        $domains = [];
        $cur = null;

        foreach (explode("\n", $out) as $line) {
            if ($line === '') {
                continue;
            }

            // A non-indented line starts a new domain block.
            if (! preg_match('/^\s/', $line)) {
                if ($cur) {
                    $domains[] = $cur;
                }
                $cur = ['name' => trim($line), 'description' => null, 'username' => null,
                    'type' => null, 'features' => [], 'quota' => null, 'quota_used' => null, 'is_sub' => false];

                continue;
            }

            if ($cur === null || ! preg_match('/^\s+([^:]+):\s*(.*)$/', $line, $m)) {
                continue;
            }

            $key = trim($m[1]);
            $val = trim($m[2]);

            match ($key) {
                'Description' => $cur['description'] = $val,
                'Username' => $cur['username'] = $val,
                'Type' => [$cur['type'] = $val, $cur['is_sub'] = str_contains(strtolower($val), 'sub-server')],
                'Features' => $cur['features'] = array_values(array_filter(explode(' ', $val))),
                'Server quota' => $cur['quota'] = $val,
                'Server quota used' => $cur['quota_used'] = $val,
                default => null,
            };
        }

        if ($cur) {
            $domains[] = $cur;
        }

        return $domains;
    }

    /** Disk/quota + feature summary for one domain (multiline parse). */
    public function domainInfo(string $boxSsh, string $domain): array
    {
        $r = $this->ssh->run($boxSsh, 'virtualmin list-domains --domain '.escapeshellarg($domain).' --multiline', 40);

        $info = [];
        foreach (explode("\n", $r['out']) as $line) {
            if (preg_match('/^\s{4}([^:]+):\s*(.*)$/', $line, $m)) {
                $info[trim($m[1])] = trim($m[2]);
            }
        }

        return $info;
    }
}
