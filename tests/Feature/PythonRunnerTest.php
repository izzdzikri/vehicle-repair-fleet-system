<?php

namespace Tests\Feature;

use App\Models\MlDataset;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ProcessTimedOutException as SymfonyTimeoutException;
use Symfony\Component\Process\Process as SymfonyProcess;
use Tests\TestCase;

class PythonRunnerTest extends TestCase
{
    use DatabaseTransactions;

    protected function createAdminAndDataset(): array
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $dataset = MlDataset::create([
            'name' => 'PythonRunner Test Dataset',
            'source_type' => 'synthetic',
            'file_path' => 'ml_datasets/test_runner.csv',
            'row_count' => 10,
            'uploaded_by' => $admin->id,
        ]);

        return [$admin, $dataset];
    }

    public function test_missing_python_binary_returns_friendly_error_without_exposing_paths_or_stderr(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();
        config(['ml.python_bin' => '/nonexistent/secret-dir/missing-python-bin']);

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-colab.run'), [
            'dataset_id' => $dataset->id,
            'action' => 'run_single_cell',
            'cell_key' => 'cell_1',
            'cells' => ['cell_1' => 'print("hello")'],
        ]);

        $response->assertStatus(500);
        $response->assertJson([
            'status' => 'error',
            'message' => 'Python not found. Set ML_PYTHON_BIN in .env',
            'stderr' => 'Python not found. Set ML_PYTHON_BIN in .env',
        ]);

        $content = $response->getContent();
        $this->assertStringNotContainsString('/nonexistent/secret-dir', $content);
        $this->assertStringNotContainsString('missing-python-bin', $content);
        $this->assertStringNotContainsString('No such file', $content);
        $this->assertStringNotContainsString('Traceback', $content);
    }

    public function test_nonzero_python_exit_returns_distinct_message_logs_stderr_and_hides_paths(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();
        config(['ml.python_bin' => '/custom/venv/bin/python3']);
        Log::spy();

        $rawStderr = "Traceback (most recent call last):\n  File \"/secret/storage/app/ml_engine/run_colab_cells.py\", line 12\nModuleNotFoundError: No module named 'sklearn'";

        Process::fake([
            '*' => Process::result(
                output: '',
                errorOutput: $rawStderr,
                exitCode: 1,
            ),
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-colab.run'), [
            'dataset_id' => $dataset->id,
            'action' => 'run_single_cell',
            'cell_key' => 'cell_1',
            'cells' => ['cell_1' => 'import sklearn'],
        ]);

        $response->assertStatus(500);
        $response->assertJson([
            'status' => 'error',
            'message' => 'The ML engine failed. Check the application log.',
            'stderr' => 'The ML engine failed. Check the application log.',
        ]);

        $content = $response->getContent();
        $this->assertStringNotContainsString('Traceback', $content);
        $this->assertStringNotContainsString('/secret/storage/app/ml_engine', $content);
        $this->assertStringNotContainsString('ModuleNotFoundError', $content);
        $this->assertStringNotContainsString('/custom/venv/bin/python3', $content);

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $msg, array $context) use ($rawStderr) {
            return $msg === 'Python script failed'
                && str_contains($context['stderr'] ?? '', $rawStderr)
                && ($context['exit_code'] ?? null) === 1;
        });
    }

    public function test_python_timeout_returns_timeout_message_and_logs_details(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();
        config(['ml.python_bin' => '/usr/bin/python3']);
        Log::spy();

        Process::fake(function () {
            $symfonyProcess = new SymfonyProcess(['/usr/bin/python3']);
            $symfonyTimeout = new SymfonyTimeoutException($symfonyProcess, SymfonyTimeoutException::TYPE_GENERAL);

            throw new ProcessTimedOutException($symfonyTimeout, Process::result(exitCode: 124));
        });

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-colab.run'), [
            'dataset_id' => $dataset->id,
            'action' => 'run_single_cell',
            'cell_key' => 'cell_1',
            'cells' => ['cell_1' => 'import time; time.sleep(999)'],
        ]);

        $response->assertStatus(500);
        $response->assertJson([
            'status' => 'error',
            'message' => 'The ML engine timed out.',
            'stderr' => 'The ML engine timed out.',
        ]);

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $msg, array $context) {
            return $msg === 'Python execution timed out'
                && ($context['timeout_seconds'] ?? null) === 180;
        });
    }

    public function test_failed_colab_experiment_logs_full_stderr_via_log_error(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();
        Log::spy();

        $rawStderr = 'ValueError: bad column at /var/app/storage/app/ml_engine/run_experiment.py:99';

        Process::fake([
            '*' => Process::result(
                output: '',
                errorOutput: $rawStderr,
                exitCode: 1,
            ),
        ]);

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-colab.commit'), [
            'dataset_id' => $dataset->id,
            'cells' => ['cell_1' => 'print(1)'],
            'run_name' => 'Failed Logging Check',
        ]);

        $response->assertStatus(500);
        $response->assertJson([
            'status' => 'error',
            'message' => 'The ML engine failed. Check the application log.',
        ]);
        $this->assertStringNotContainsString('/var/app/storage', $response->getContent());

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $msg, array $context) use ($rawStderr) {
            return $msg === 'Python script failed'
                && str_contains($context['stderr'] ?? '', $rawStderr);
        });
    }

    public function test_simulator_reports_php_fallback_engine_when_python_fails(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        config(['ml.python_bin' => '/nonexistent/missing-python']);

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-simulator.run'), [
            'days_since_service' => 180,
            'km_since_service' => 12000,
            'interval_km' => 10000,
            'interval_months' => 6,
            'daily_km' => 65,
            'terrain_severity' => 1.5,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'engine' => 'php_fallback',
        ]);
    }

    public function test_simulator_handles_missing_trained_models_directory_gracefully(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $nonExistentModelsDir = sys_get_temp_dir().'/missing_ml_models_'.uniqid();
        config(['ml.models_dir' => $nonExistentModelsDir]);

        // Even if Python binary is configured, missing .pkl models fall back cleanly without a stack trace
        Process::fake();

        $response = $this->actingAs($admin)->postJson(route('admin.researcher-simulator.run'), [
            'days_since_service' => 120,
            'km_since_service' => 8000,
            'interval_km' => 10000,
            'interval_months' => 6,
            'daily_km' => 50,
            'terrain_severity' => 1.0,
        ]);

        $response->assertStatus(200);
        $response->assertJson([
            'status' => 'success',
            'engine' => 'php_fallback',
        ]);
        $this->assertStringContainsString('No trained model yet', $response->json('notice') ?? '');
        $this->assertStringNotContainsString('Traceback', $response->getContent());
        Process::assertNothingRan();
    }

    public function test_colab_runner_succeeds_with_configured_tiny_fake_script(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();

        $fakeScript = tempnam(sys_get_temp_dir(), 'fake_py_');
        $scriptBody = <<<'SH'
#!/bin/sh
printf '{"status":"success","cell_results":{"cell_1":{"status":"success","stdout":"fake ok","stderr":"","execution_time_ms":2}}}\n'
SH;
        file_put_contents($fakeScript, $scriptBody);
        chmod($fakeScript, 0755);

        try {
            config(['ml.python_bin' => $fakeScript]);

            $response = $this->actingAs($admin)->postJson(route('admin.researcher-colab.run'), [
                'dataset_id' => $dataset->id,
                'action' => 'run_single_cell',
                'cell_key' => 'cell_1',
                'cells' => ['cell_1' => 'print("fake ok")'],
            ]);

            $response->assertStatus(200);
            $response->assertJson([
                'status' => 'success',
                'cell_results' => [
                    'cell_1' => [
                        'status' => 'success',
                        'stdout' => 'fake ok',
                        'stderr' => '',
                    ],
                ],
            ]);
        } finally {
            if (file_exists($fakeScript)) {
                @unlink($fakeScript);
            }
        }
    }
}
