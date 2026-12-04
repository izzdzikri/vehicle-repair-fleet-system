<?php

namespace Tests\Feature;

use App\Models\CompanyDocument;
use App\Models\MlDataset;
use App\Models\MlExperiment;
use App\Models\MlModelMetric;
use App\Models\MlPredictionComparison;
use App\Models\User;
use App\Support\CsvSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IntegrityAndUploadFixesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected array $tempDirs = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    public function test_colab_commit_tags_engine_python_and_exports_include_engine(): void
    {
        $dataset = MlDataset::create([
            'name' => 'Engine Tag Dataset',
            'source_type' => 'synthetic',
            'file_path' => 'ml_datasets/dummy.csv',
            'row_count' => 10,
            'uploaded_by' => $this->admin->id,
        ]);

        Process::fake([
            '*' => Process::result(
                output: json_encode([
                    'status' => 'completed',
                    'row_count' => 10,
                    'has_labels' => true,
                    'models' => [
                        'rule_based' => [
                            'accuracy' => 0.85,
                            'precision_macro' => 0.84,
                            'recall_macro' => 0.83,
                            'f1_macro' => 0.835,
                            'high_urgency_recall' => 0.88,
                        ],
                    ],
                    'predictions' => [],
                ]),
                exitCode: 0,
            ),
        ]);

        $commitRes = $this->actingAs($this->admin)->postJson(route('admin.researcher-colab.commit'), [
            'dataset_id' => $dataset->id,
            'cells' => ['cell_1' => 'print("ok")'],
            'run_name' => 'Colab Engine Tag Run',
        ]);

        $commitRes->assertStatus(200)->assertJson(['status' => 'success']);

        $experiment = MlExperiment::where('run_name', 'Colab Engine Tag Run')->latest('id')->first();
        $this->assertNotNull($experiment);
        $this->assertEquals('python', $experiment->engine);

        $indexRes = $this->actingAs($this->admin)->get(route('admin.predictive-analytics.index'));
        $indexRes->assertStatus(200)->assertSee('python');

        $panelRes = $this->actingAs($this->admin)->get(route('admin.researcher-panel', ['experiment_id' => $experiment->id]));
        $panelRes->assertStatus(200)->assertSee('Engine: python');

        $latexRes = $this->actingAs($this->admin)->getJson(route('admin.researcher-panel.export-latex', $experiment));
        $latexRes->assertStatus(200);
        $this->assertStringContainsString('\textbf{Engine}', $latexRes->json('latex_table'));
        $this->assertStringContainsString('python', $latexRes->json('latex_table'));
    }

    public function test_upload_dataset_stores_in_configured_dir_and_trains_same_file(): void
    {
        $tempDir = sys_get_temp_dir().'/teraju_datasets_'.uniqid();
        $this->tempDirs[] = $tempDir;
        config(['ml.dataset_dir' => $tempDir]);

        $csv = "vehicle_id,plate_number,service_type,year,days_since_service,km_since_service,interval_km,interval_months,daily_km,terrain_severity,vehicle_age,total_mileage,fuel_type,owner_type,urgency_label\n";
        for ($i = 1; $i <= 12; $i++) {
            $urgency = match ($i % 3) {
                0 => 'HIGH',
                1 => 'MEDIUM',
                default => 'LOW',
            };
            $days = $urgency === 'HIGH' ? 210 : ($urgency === 'MEDIUM' ? 175 : 30);
            $km = $urgency === 'HIGH' ? 12000 : ($urgency === 'MEDIUM' ? 9500 : 2000);
            $csv .= "{$i},JQR-{$i},Oil & Filter Change,2026,{$days},{$km},10000,6,50,1.0,3,45000,petrol,corporate,{$urgency}\n";
        }

        $file = UploadedFile::fake()->createWithContent('upload_train_roundtrip.csv', $csv);

        $uploadRes = $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $file,
            'dataset_name' => 'Roundtrip Upload Test',
            'source_type' => 'synthetic',
        ]);

        $uploadRes->assertSessionHas('success');

        $dataset = MlDataset::where('name', 'Roundtrip Upload Test')->latest('id')->first();
        $this->assertNotNull($dataset);
        $this->assertEquals(12, $dataset->row_count);
        $this->assertStringStartsWith($tempDir.DIRECTORY_SEPARATOR, $dataset->absolute_path);
        $this->assertFileExists($dataset->absolute_path);

        $trainRes = $this->actingAs($this->admin)->post(route('admin.predictive-analytics.run'), [
            'dataset_id' => $dataset->id,
            'algorithms' => ['rule_based', 'decision_tree'],
            'split_ratio' => 0.75,
            'seed' => 42,
        ]);

        $trainRes->assertSessionHas('success');

        $experiment = MlExperiment::where('dataset_id', $dataset->id)->latest('id')->first();
        $this->assertNotNull($experiment);
        $this->assertEquals('completed', $experiment->status);
        $this->assertEquals('php', $experiment->engine);
    }

    public function test_company_document_preview_uses_server_mime_and_safe_content_disposition(): void
    {
        Storage::fake('private');

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        $storedPath = 'company_documents/test_hostile.pdf';
        Storage::disk('private')->put($storedPath, $pdfBytes);

        $doc = CompanyDocument::create([
            'title' => 'Hostile Name Doc',
            'category' => 'ssm_certificate',
            'reference_no' => 'SSM-HOSTILE-1',
            'issue_date' => '2026-01-01',
            'expiry_date' => '2026-12-31',
            'file_path' => $storedPath,
            'original_name' => "evil\"; filename=\"hacked.exe\"\r\nX-Injected: yes.pdf",
            'mime' => 'text/html', // Spoofed DB value should NOT be trusted
            'size' => strlen($pdfBytes),
            'uploaded_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.documents.preview', $doc));

        $response->assertStatus(200);
        $this->assertEquals('application/pdf', $response->headers->get('Content-Type'));
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertStringStartsWith('inline;', $disposition);
        $this->assertStringNotContainsString("\r", $disposition);
        $this->assertStringNotContainsString("\n", $disposition);
        $this->assertFalse($response->headers->has('X-Injected'));
    }

    public function test_csv_export_neutralizes_formula_injection_and_keeps_numbers_numeric(): void
    {
        $this->assertSame("'".'=SUM(A1:A2)', CsvSanitizer::sanitizeCell('=SUM(A1:A2)'));
        $this->assertSame("'".'+cmd|calc', CsvSanitizer::sanitizeCell('+cmd|calc'));
        $this->assertSame("'".'-1+1', CsvSanitizer::sanitizeCell('-1+1'));
        $this->assertSame("'".'@SUM(1,1)', CsvSanitizer::sanitizeCell('@SUM(1,1)'));
        $this->assertSame(-5, CsvSanitizer::sanitizeCell(-5));
        $this->assertSame('-12.5', CsvSanitizer::sanitizeCell('-12.5'));

        $dataset = MlDataset::create([
            'name' => '=HYPERLINK("http://evil.example","Click")',
            'source_type' => 'synthetic',
            'file_path' => 'ml_datasets/dummy.csv',
            'row_count' => 1,
            'uploaded_by' => $this->admin->id,
        ]);

        $experiment = MlExperiment::create([
            'dataset_id' => $dataset->id,
            'run_name' => '@malicious_run',
            'split_ratio' => 0.80,
            'status' => 'completed',
            'engine' => 'php',
        ]);

        MlModelMetric::create([
            'experiment_id' => $experiment->id,
            'algorithm' => 'rule_based',
            'accuracy' => 0.90,
        ]);

        MlPredictionComparison::create([
            'experiment_id' => $experiment->id,
            'vehicle_identifier' => '+EVIL-001',
            'service_type' => '=CMD|calc!A0',
            'ground_truth_label' => 'HIGH',
            'rb_prediction' => 'HIGH',
            'rb_confidence' => 92.5,
            'rb_days_remaining' => -5,
            'consensus_label' => 'HIGH',
            'agreement_rate' => '5/5',
            'staff_notes' => '-danger note',
            'staff_verification_status' => 'pending',
        ]);

        $response = $this->actingAs($this->admin)
            ->get(route('admin.researcher-panel.export-csv', $experiment));

        $response->assertStatus(200);
        $csv = $response->streamedContent();

        $this->assertStringContainsString("'@malicious_run", $csv);
        $this->assertStringContainsString("'+EVIL-001", $csv);
        $this->assertStringContainsString("'=CMD|calc!A0", $csv);
        $this->assertStringContainsString("'-danger note", $csv);
        $this->assertStringContainsString(',-5,', $csv);
        $this->assertStringContainsString(',php', $csv);
    }
}
