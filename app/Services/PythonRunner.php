<?php

namespace App\Services;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Throwable;

class PythonRunner
{
    public const ERROR_MISSING_BINARY = 'Python not found. Set ML_PYTHON_BIN in .env';

    public const ERROR_EXECUTION_FAILED = 'The ML engine failed. Check the application log.';

    public const ERROR_TIMED_OUT = 'The ML engine timed out.';

    /**
     * Backwards-compatible alias for the missing-binary message.
     */
    public const ERROR_MESSAGE = self::ERROR_MISSING_BINARY;

    /**
     * Execute a Python script using the configured binary and timeout.
     *
     * Logs detailed stderr, exit codes, and exceptions internally and returns
     * a safe user-facing error message without exposing raw stderr or paths.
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
                'error' => self::ERROR_MISSING_BINARY,
            ];
        }

        $command = array_merge([$pythonBin, $scriptPath], $arguments);

        try {
            $result = Process::timeout($timeoutSeconds)->run($command);
        } catch (ProcessTimedOutException $e) {
            Log::error('Python execution timed out', [
                'python_bin' => $pythonBin,
                'script' => $scriptPath,
                'timeout_seconds' => $timeoutSeconds,
                'exception' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'output' => '',
                'error' => self::ERROR_TIMED_OUT,
            ];
        } catch (Throwable $e) {
            Log::error('Python execution exception', [
                'python_bin' => $pythonBin,
                'script' => $scriptPath,
                'exception' => $e->getMessage(),
            ]);

            return [
                'ok' => false,
                'output' => '',
                'error' => $this->looksLikeMissingBinary($e->getMessage())
                    ? self::ERROR_MISSING_BINARY
                    : self::ERROR_EXECUTION_FAILED,
            ];
        }

        if (! $result->successful()) {
            $exitCode = $result->exitCode();
            $stderr = $result->errorOutput();

            Log::error('Python script failed', [
                'python_bin' => $pythonBin,
                'script' => $scriptPath,
                'exit_code' => $exitCode,
                'stderr' => $stderr,
            ]);

            $isMissingBinary = in_array($exitCode, [127, 9009], true)
                || $this->looksLikeMissingBinary($stderr);

            return [
                'ok' => false,
                'output' => '',
                'error' => $isMissingBinary
                    ? self::ERROR_MISSING_BINARY
                    : self::ERROR_EXECUTION_FAILED,
            ];
        }

        return [
            'ok' => true,
            'output' => $result->output(),
            'error' => null,
        ];
    }

    private function looksLikeMissingBinary(string $text): bool
    {
        $lower = strtolower($text);

        return str_contains($lower, 'command not found')
            || str_contains($lower, 'is not recognized as an internal or external command')
            || (str_contains($lower, 'no such file or directory') && str_contains($lower, 'sh:'));
    }
}
