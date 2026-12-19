<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class SshRunner
{
    /**
     * Run a command on a box over SSH. Returns ok/out/err/code.
     *
     * @return array{ok:bool,out:string,err:string,code:int|null}
     */
    public function run(string $sshTarget, string $command, int $timeout = 60): array
    {
        $key = config('ops.ssh_key');

        $args = [
            'ssh',
            '-o', 'ConnectTimeout=15',
            '-o', 'BatchMode=yes',
            '-o', 'StrictHostKeyChecking=accept-new',
        ];
        if ($kh = config('ops.known_hosts')) {
            $args[] = '-o';
            $args[] = 'UserKnownHostsFile='.$kh;
        }
        $args[] = '-i';
        $args[] = $key;
        $args[] = $sshTarget;
        $args[] = $command;

        $process = new Process($args);
        $process->setTimeout($timeout);
        $process->run();

        return [
            'ok' => $process->isSuccessful(),
            'out' => $process->getOutput(),
            'err' => $process->getErrorOutput(),
            'code' => $process->getExitCode(),
        ];
    }

    /** Resolve a box config row by its key. */
    public static function box(string $key): ?array
    {
        foreach (config('ops.boxes') as $box) {
            if ($box['key'] === $key) {
                return $box;
            }
        }

        return null;
    }
}
