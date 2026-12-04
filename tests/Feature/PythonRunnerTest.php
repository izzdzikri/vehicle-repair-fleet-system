<?php

namespace Tests\Feature;

use App\Models\MlDataset;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Process;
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

    public function test_nonzero_python_exit_hides_raw_stderr_and_paths_from_browser(): void
    {
        [$admin, $dataset] = $this->createAdminAndDataset();
        config(['ml.python_bin' => '/custom/venv/bin/python3']);

        Process::fake([
            '*' => Process::result(
                output: '',
                errorOutput: "Traceback (most recent call last):\n  File \"/secret/storage/app/ml_engine/run_colab_cells.py\", line 12\nModuleNotFoundError: No module named 'sklearn'",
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
            'message' => 'Python not found. Set ML_PYTHON_BIN in .env',
        ]);

        $content = $response->getContent();
        $this->assertStringNotContainsString('Traceback', $content);
        $this->assertStringNotContainsString('/secret/storage/app/ml_engine', $content);
        $this->assertStringNotContainsString('ModuleNotFoundError', $content);
        $this->assertStringNotContainsString('/custom/venv/bin/python3', $content);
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
