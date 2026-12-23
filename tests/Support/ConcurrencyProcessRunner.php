<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ConcurrencyProcessRunner
{
    private string $directory;

    private array $jobs = [];

    public function __construct()
    {
        $this->assertSafeDatabase();

        $this->directory = sys_get_temp_dir()
            . '/dc-concurrency-' . Str::uuid();

        if (!mkdir($this->directory, 0700)) {
            throw new RuntimeException(
                'Cannot create concurrency directory.'
            );
        }
    }

    private function assertSafeDatabase(): void
    {
        if (
            !app()->environment('testing')
            || DB::selectOne(
                'SELECT current_database() AS name'
            )->name !== 'dentalcare_concurrency_test'
        ) {
            throw new RuntimeException(
                'Unsafe concurrency environment.'
            );
        }
    }

    public function start(
        string $worker,
        array $payload
    ): string {
        $this->assertSafeDatabase();

        $workerPath = realpath(base_path($worker));
        $supportPath = realpath(base_path('tests/Support'));

        if (
            $workerPath === false
            || $supportPath === false
            || !str_starts_with(
                $workerPath,
                $supportPath . DIRECTORY_SEPARATOR
            )
            || !is_file($workerPath)
        ) {
            throw new RuntimeException('Invalid worker path.');
        }

        $name = 'dc-race-' . Str::uuid();

        $result = "{$this->directory}/{$name}.json";
        $log = "{$this->directory}/{$name}.log";
        $error = "{$this->directory}/{$name}.err";

        $job = array_merge($payload, [
            'name' => $name,
            'result' => $result,
        ]);

        $env = array_merge(getenv(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'dentalcare_concurrency_test',
            'DC_CONCURRENCY_JOB' => json_encode(
                $job,
                JSON_THROW_ON_ERROR
            ),
        ]);

        $process = proc_open(
            [
                PHP_BINARY,
                base_path('vendor/bin/phpunit'),
                '--configuration',
                base_path('phpunit.concurrency.xml'),
                $workerPath,
            ],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $log, 'w'],
                2 => ['file', $error, 'w'],
            ],
            $pipes,
            base_path(),
            $env
        );

        if (!is_resource($process)) {
            throw new RuntimeException(
                'Cannot start concurrency worker.'
            );
        }

        $this->jobs[$name] = [
            'process' => $process,
            'result' => $result,
            'log' => $log,
            'error' => $error,
            'exit_code' => null,
        ];

        fclose($pipes[0]);

        return $name;
    }

    public function waitUntilBlocked(
        array $names,
        int $timeout = 15
    ): void {
        $this->assertSafeDatabase();

        if (
            $names === []
            || count($names) !== count(array_unique($names))
        ) {
            throw new RuntimeException(
                'Invalid worker names.'
            );
        }

        foreach ($names as $name) {
            if (!isset($this->jobs[$name])) {
                throw new RuntimeException(
                    "Unknown worker: {$name}"
                );
            }
        }

        $placeholders = implode(
            ', ',
            array_fill(0, count($names), '?')
        );

        $deadline = microtime(true) + $timeout;

        do {
            foreach ($names as $name) {
                if (!$this->isRunning($name)) {
                    throw new RuntimeException(
                        "Worker exited before blocking: {$name}\n"
                        . $this->diagnostics($name)
                    );
                }
            }

            DB::select('SELECT pg_stat_clear_snapshot()');

            $waiting = DB::selectOne(
                "SELECT COUNT(DISTINCT application_name) AS n
                 FROM pg_stat_activity
                 WHERE datname = current_database()
                   AND application_name IN ({$placeholders})
                   AND cardinality(pg_blocking_pids(pid)) > 0",
                $names
            )->n;

            if ((int) $waiting === count($names)) {
                return;
            }

            usleep(50000);
        } while (microtime(true) < $deadline);

        throw new RuntimeException(
            'Workers did not reach the expected lock state. '
            . "Diagnostics: {$this->directory}"
        );
    }

    public function collect(int $timeout = 40): array
    {
        $deadline = microtime(true) + $timeout;

        do {
            $running = false;

            foreach (array_keys($this->jobs) as $name) {
                if ($this->isRunning($name)) {
                    $running = true;
                }
            }

            if (!$running) {
                break;
            }

            usleep(50000);
        } while (microtime(true) < $deadline);

        $results = [];

        foreach (array_keys($this->jobs) as $name) {
            if ($this->isRunning($name)) {
                throw new RuntimeException(
                    "Worker timed out: {$name}\n"
                    . $this->diagnostics($name)
                );
            }

            $job = $this->jobs[$name];

            if ($job['exit_code'] !== 0) {
                throw new RuntimeException(
                    "Worker failed: {$name}\n"
                    . $this->diagnostics($name)
                );
            }

            if (!is_file($job['result'])) {
                throw new RuntimeException(
                    "Worker result missing: {$name}\n"
                    . $this->diagnostics($name)
                );
            }

            $result = json_decode(
                file_get_contents($job['result']),
                true,
                512,
                JSON_THROW_ON_ERROR
            );

            if (!is_array($result)) {
                throw new RuntimeException(
                    "Invalid worker result: {$name}"
                );
            }

            $results[$name] = $result;
        }

        return $results;
    }

    private function isRunning(string $name): bool
    {
        if ($this->jobs[$name]['exit_code'] !== null) {
            return false;
        }

        $status = proc_get_status(
            $this->jobs[$name]['process']
        );

        if (!$status['running']) {
            $this->jobs[$name]['exit_code'] =
                $status['exitcode'];
        }

        return $status['running'];
    }

    private function diagnostics(string $name): string
    {
        $job = $this->jobs[$name];

        return implode("\n", [
            "Directory: {$this->directory}",
            'STDOUT:',
            is_file($job['log'])
                ? file_get_contents($job['log'])
                : '',
            'STDERR:',
            is_file($job['error'])
                ? file_get_contents($job['error'])
                : '',
        ]);
    }

    public function directory(): string
    {
        return $this->directory;
    }

    public function close(bool $removeLogs = false): void
    {
        foreach ($this->jobs as $name => $job) {
            if (!is_resource($job['process'])) {
                continue;
            }

            if ($this->isRunning($name)) {
                proc_terminate($job['process'], 9);
            }

            proc_close($job['process']);
        }

        $this->jobs = [];

        if ($removeLogs && is_dir($this->directory)) {
            foreach (glob($this->directory . '/*') ?: [] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }

            rmdir($this->directory);
        }
    }
}
