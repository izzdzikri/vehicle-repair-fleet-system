<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

class PythonRunner
{
    public const ERROR_MESSAGE = 'Python not found. Set ML_PYTHON_BIN in .env';

    /**
     * Execute a Python script using the configured binary and timeout.
     *
     * Logs full failure details internally and returns a safe user-facing
     * error message without exposing raw stderr or filesystem paths.
     *
     * @param  array<int, string>  $arguments
     * @return array{ok: bool, output: string, error: ?string}
     */
    public function run(string $scriptPath, array $arguments = [], int $timeoutSeconds = 120): array
    {
        $pythonBin = trim((string) config('ml.python_bin'));
        if ($pythonBin === '') {
            Log::error('Python binary not configured (ml.python_bin is empty)', [
                'script' => $scriptPath,
            ]);

            return [
                'ok' => false,
                'output' => '',
                'error' => self::ERROR_MESSAGE,
            ];
        }

        $command = array_merge([$pythonBin, $scriptPath], $arguments);

        try {
            $result = Process::timeout($timeoutSeconds)->run($command);
        } catch (Throwable $e) {
            Log::error('Python execution exception', [
                'python_bin' => $pythonBin,
                'script' => $scriptPath,
                'exception' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'output' => '',
                'error' => self::ERROR_MESSAGE,
            ];
        }

        if (! $result->successful()) {
            Log::error('Python script failed', [
                'python_bin' => $pythonBin,
                'script' => $scriptPath,
                'exit_code' => $result->exitCode(),
                'stderr' => $result->errorOutput(),
            ]);

            return [
                'ok' => false,
                'output' => '',
                'error' => self::ERROR_MESSAGE,
            ];
        }

        return [
            'ok' => true,
            'output' => $result->output(),
            'error' => null,
        ];
    }
}
