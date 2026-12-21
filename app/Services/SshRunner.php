<?php

namespace App\Services;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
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
        $process = new Process($this->sshArgs($sshTarget, $command));
        $process->setTimeout($timeout);
        $process->run();

        return $this->result($process);
    }

    /**
     * Run several SSH commands concurrently and collect their results.
     *
     * All processes are started up front, then polled, so the wall-clock cost is
     * roughly the slowest single command rather than the sum of them. Each result
     * carries an 'elapsed' value: that command's own duration in seconds.
     *
     * @param  array<array-key,array{target:string,command:string}>  $jobs  keyed by caller id
     * @return array<array-key,array{ok:bool,out:string,err:string,code:int|null,elapsed:float}>  same keys as $jobs
     */
    public function runMany(array $jobs, int $timeout = 60): array
    {
        $specs = [];
        foreach ($jobs as $id => $job) {
            $specs[$id] = ['ssh' => $job['target'], 'command' => $job['command']];
        }

        return $this->awaitMany($this->startMany($specs, $timeout));
    }

    /**
     * Start a batch of commands concurrently and return without waiting, so the
     * caller can do other work (e.g. HTTP calls) while they run. Each spec is
     * ['ssh' => $target, 'command' => $cmd]; a null/'local' ssh runs locally.
     *
     * @param  array<array-key,array{ssh:?string,command:string}>  $specs  keyed by caller id
     * @return array<array-key,array{proc:Process,start:float}>  started handles for awaitMany()
     */
    public function startMany(array $specs, int $timeout = 60): array
    {
        $started = [];
        foreach ($specs as $id => $spec) {
            $target = $spec['ssh'] ?? null;
            $p = (! empty($target) && $target !== 'local')
                ? new Process($this->sshArgs($target, $spec['command']))
                : Process::fromShellCommandline($spec['command']);
            $p->setTimeout($timeout);
            $p->start();
            $started[$id] = ['proc' => $p, 'start' => microtime(true)];
        }

        return $started;
    }

    /**
     * Wait for a batch of started handles (from startMany) to finish, polling so
     * they continue running concurrently. Each result carries 'elapsed': that
     * command's own duration from its start, not skewed by polling order.
     *
     * @param  array<array-key,array{proc:Process,start:float}>  $started
     * @return array<array-key,array{ok:bool,out:string,err:string,code:int|null,elapsed:float}>  same keys
     */
    public function awaitMany(array $started): array
    {
        $results = [];
        while (count($results) < count($started)) {
            foreach ($started as $id => $h) {
                if (isset($results[$id])) {
                    continue;
                }
                $p = $h['proc'];
                try {
                    if (! $p->isRunning()) {
                        $results[$id] = $this->result($p) + ['elapsed' => round(microtime(true) - $h['start'], 2)];
                    }
                } catch (ProcessTimedOutException $e) {
                    $p->stop(0);
                    $results[$id] = [
                        'ok' => false,
                        'out' => $p->getOutput(),
                        'err' => 'command timed out',
                        'code' => null,
                        'elapsed' => round(microtime(true) - $h['start'], 2),
                    ];
                }
            }

            if (count($results) < count($started)) {
                usleep(50_000); // 50ms between polls
            }
        }

        return $results;
    }

    /** Build the argv for an SSH invocation (shared by run and runMany). */
    protected function sshArgs(string $sshTarget, string $command): array
    {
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
        $args[] = config('ops.ssh_key');
        $args[] = $sshTarget;
        $args[] = $command;

        return $args;
    }

    /** @return array{ok:bool,out:string,err:string,code:int|null} */
    protected function result(Process $process): array
    {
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
