<?php

namespace App\Services;

class KumaReader
{
    public function __construct(protected SshRunner $ssh) {}

    /**
     * Latest status per active monitor from Uptime Kuma's SQLite DB.
     * status: 1=up, 0=down, 2=pending, 3=maintenance, -1=no data yet.
     *
     * @return array<int,array{name:string,status:int}>
     */
    public function statuses(): array
    {
        $k = config('ops.kuma');

        $sql = 'SELECT m.name, COALESCE('
            .'(SELECT h.status FROM heartbeat h WHERE h.monitor_id=m.id ORDER BY h.time DESC LIMIT 1), -1) '
            .'FROM monitor m WHERE m.active=1 ORDER BY m.name;';

        $cmd = sprintf('docker exec %s sqlite3 %s %s',
            escapeshellarg($k['container']),
            escapeshellarg($k['db']),
            escapeshellarg($sql),
        );

        $r = $this->ssh->run($k['ssh'], $cmd, 30);

        $rows = [];
        foreach (explode("\n", trim($r['out'])) as $line) {
            if ($line === '') {
                continue;
            }
            [$name, $status] = array_pad(explode('|', $line, 2), 2, '-1');
            $rows[] = ['name' => $name, 'status' => (int) $status];
        }

        return $rows;
    }

    /** @return array{up:int,down:int,total:int,not_up:array<int,array>} */
    public function summary(): array
    {
        $rows = $this->statuses();
        $up = array_filter($rows, fn ($r) => $r['status'] === 1);
        $notUp = array_values(array_filter($rows, fn ($r) => $r['status'] !== 1));

        return [
            'up' => count($up),
            'down' => count($notUp),
            'total' => count($rows),
            'not_up' => $notUp,
        ];
    }
}
