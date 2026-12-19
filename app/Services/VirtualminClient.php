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
