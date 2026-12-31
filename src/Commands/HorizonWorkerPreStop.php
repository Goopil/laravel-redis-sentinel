<?php

namespace Goopil\LaravelRedisSentinel\Commands;

use Goopil\LaravelRedisSentinel\Concerns\EmitsWorkerEvents;
use Goopil\LaravelRedisSentinel\Concerns\Loggable;
use Goopil\LaravelRedisSentinel\Events\HorizonWorkerTerminateFailed;
use Goopil\LaravelRedisSentinel\Events\HorizonWorkerTerminating;
use Goopil\LaravelRedisSentinel\Exceptions\ConfigurationException;
use Illuminate\Cache\CacheManager;
use Illuminate\Config\Repository as ConfigRepository;
use Illuminate\Console\Command;
use Laravel\Horizon\Contracts\MasterSupervisorRepository as MasterSupervisorRepositoryAlias;
use Laravel\Horizon\MasterSupervisor;
use Symfony\Component\Process\Process;

class HorizonWorkerPreStop extends Command
{
    use EmitsWorkerEvents;
    use Loggable;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'horizon:pre-stop
                            {--wait : Wait for all workers to terminate}
                            {--start-command=}
                            {--timeout=60}
                            ';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Terminate horizon the master supervisor on one machine only';

    /**
     * Execute the console command.
     *
     * Contract under Redis faults (#49): the supervisor lookup may surface a
     * transport failure; the artisan CLI renders it and exits 1, bounded by the
     * connection retry settings. Kubernetes ignores preStop hook failures, so the
     * contract is a bounded completion, never a hang.
     */
    public function handle(
        ConfigRepository $config,
        CacheManager $cache,
        MasterSupervisorRepositoryAlias $masters
    ): int {
        if (! extension_loaded('pcntl') || ! extension_loaded('posix')) {
            throw new ConfigurationException('pcntl & posix extension are required to run this command');
        }

        if ($config->get('horizon.fast_termination')) {
            $cache->forever(
                'horizon:terminate:wait', $this->option('wait')
            );
        }

        $startCommand = $this->option('start-command');

        if (! is_string($startCommand) || $startCommand === '') {
            $startCommand = 'php artisan horizon';
        }

        $pid = collect($masters->all())
            ->filter(fn ($master) => str_starts_with($master->name, MasterSupervisor::basename().'-'))
            ->map(fn ($master) => (int) ($master->pid ?? 0))
            ->filter()
            ->first() ?? $this->resolvePidByPgrep($startCommand);

        if ($pid) {
            $this->info(sprintf(
                'Sending TERM Signal To Process: %s',
                $pid
            ));

            if (! posix_kill($pid, SIGTERM)) {
                $error = posix_strerror(posix_get_last_error());

                $this->error(
                    sprintf(
                        'Failed to kill command:%s with process: {%s} (%s)',
                        $startCommand,
                        $pid,
                        $error
                    )
                );

                $this->emitFailureEvent(new HorizonWorkerTerminateFailed(
                    startCommand: $startCommand,
                    pid: $pid,
                    reason: $error,
                ));

                return 1;
            } else {
                $this->info(
                    sprintf(
                        'Killed command:%s with process: {%s}',
                        $startCommand,
                        $pid,
                    )
                );

                $this->emitSuccessEvent(new HorizonWorkerTerminating(
                    pid: $pid,
                    startCommand: $startCommand,
                ));
            }
        } else {
            $this->error(sprintf(
                'failed to find command %s pid',
                $startCommand
            ));

            $this->emitFailureEvent(new HorizonWorkerTerminateFailed(
                startCommand: $startCommand,
                pid: null,
                reason: sprintf('failed to find command %s pid', $startCommand),
            ));

            return 1;
        }

        return 0;
    }

    /**
     * Fallback PID lookup through pgrep -f when no Horizon master supervisor is
     * registered. pgrep -f matches the pre-stop's own command line (it contains
     * the start command); killing our own PID would abort the hook exactly when
     * Horizon is already gone — the only case that runs this branch.
     */
    private function resolvePidByPgrep(string $startCommand): ?int
    {
        $process = $this->buildPgrepProcess($startCommand, (int) $this->option('timeout'));

        $process->run();

        $ownPid = (int) (getmypid() ?: 0);
        $pids = array_values(array_filter(
            array_map(trim(...), explode("\n", trim($process->getOutput()))),
            fn (string $line): bool => ctype_digit($line) && (int) $line !== $ownPid
        ));

        return $pids === [] ? null : (int) $pids[0];
    }

    protected function buildPgrepProcess(string $startCommand, int $timeout): Process
    {
        return new Process(['pgrep', '-f', $startCommand], timeout: $timeout);
    }
}
