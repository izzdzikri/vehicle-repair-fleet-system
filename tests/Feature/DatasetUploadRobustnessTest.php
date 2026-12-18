<?php

namespace Tests\Feature;

use App\Models\MlDataset;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

class DatasetUploadRobustnessTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected array $tempPaths = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $dir = sys_get_temp_dir().'/teraju_upload_robust_'.uniqid();
        $this->tempPaths[] = $dir;
        config(['ml.dataset_dir' => $dir]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempPaths as $p) {
            if (is_dir($p)) {
                File::deleteDirectory($p);
            } elseif (file_exists($p)) {
                @unlink($p);
            }
        }

        parent::tearDown();
    }

    public function test_csv_with_utf8_bom_is_accepted_and_trimmed(): void
    {
        $csv = "\xEF\xBB\xBFplate_number,service_type,days_since_service,km_since_service,urgency_label\n"
            ."BOM-001,Oil Change,180,9000,HIGH\n"
            ."BOM-002,Brake Check,45,1500,LOW\n";

        $file = UploadedFile::fake()->createWithContent('bom_fleet.csv', $csv);

        $preview = $this->actingAs($this->admin)->postJson(route('admin.predictive-analytics.preview-dataset'), [
            'dataset_file' => $file,
        ]);
        $preview->assertStatus(200)->assertJson([
            'status' => 'success',
            'total_rows' => 2,
        ]);
        $this->assertEquals('plate_number', $preview->json('headers.0'));

        $file2 = UploadedFile::fake()->createWithContent('bom_fleet.csv', $csv);
        $upload = $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $file2,
            'dataset_name' => 'BOM CSV Test',
            'source_type' => 'synthetic',
        ]);
        $upload->assertSessionHas('success');
        $this->assertDatabaseHas('ml_datasets', ['name' => 'BOM CSV Test', 'row_count' => 2]);
    }

    public function test_csv_with_semicolon_delimiter_is_accepted_and_parsed(): void
    {
        $csv = "plate_number;service_type;days_since_service;km_since_service;urgency_label\n"
            ."SEMI-001;Oil Change;190;11000;HIGH\n"
            ."SEMI-002;Tyre Rotation;30;1200;LOW\n"
            ."SEMI-003;Battery Check;165;8500;MEDIUM\n";

        $file = UploadedFile::fake()->createWithContent('semicolon_fleet.csv', $csv);

        $preview = $this->actingAs($this->admin)->postJson(route('admin.predictive-analytics.preview-dataset'), [
            'dataset_file' => $file,
        ]);
        $preview->assertStatus(200)->assertJson([
            'status' => 'success',
            'total_rows' => 3,
        ]);
        $this->assertCount(5, $preview->json('headers'));
        $this->assertEquals('SEMI-001', $preview->json('preview_rows.0.plate_number'));

        $file2 = UploadedFile::fake()->createWithContent('semicolon_fleet.csv', $csv);
        $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $file2,
            'dataset_name' => 'Semicolon CSV Test',
            'source_type' => 'synthetic',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('ml_datasets', ['name' => 'Semicolon CSV Test', 'row_count' => 3]);
    }

    public function test_csv_reported_as_text_plain_by_finfo_is_accepted(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'plain_csv_');
        $this->tempPaths[] = $tmpFile;
        file_put_contents($tmpFile, "plate_number,service_type,urgency_label\nPLAIN-1,Engine Oil,LOW\n");

        // finfo detects plain text without a .csv MIME header
        $uploaded = new UploadedFile($tmpFile, 'plain_data.csv', 'text/plain', null, true);

        $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $uploaded,
            'dataset_name' => 'Plain Text CSV Test',
            'source_type' => 'synthetic',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('ml_datasets', ['name' => 'Plain Text CSV Test', 'row_count' => 1]);
    }

    public function test_genuine_xlsx_with_shared_strings_is_accepted_and_parsed(): void
    {
        $xlsxPath = tempnam(sys_get_temp_dir(), 'real_xlsx_').'.xlsx';
        $this->tempPaths[] = $xlsxPath;

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($xlsxPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/>'
            .'</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheets>'
            .'<sheet name="Sheet1" sheetId="1" r:id="rId1" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"/>'
            .'</sheets></workbook>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/>'
            .'</Relationships>');

        $strings = ['plate_number', 'service_type', 'days_since_service', 'urgency_label', 'XLSX-100', 'Oil Change', 'HIGH', 'XLSX-200', 'Brake Service', 'LOW'];
        $siXml = '';
        foreach ($strings as $s) {
            $siXml .= '<si><t>'.htmlspecialchars($s).'</t></si>';
        }
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="'.count($strings).'" uniqueCount="'.count($strings).'">'.$siXml.'</sst>');

        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>4</v></c><c r="B2" t="s"><v>5</v></c><c r="C2"><v>200</v></c><c r="D2" t="s"><v>6</v></c></row>'
            .'<row r="3"><c r="A3" t="s"><v>7</v></c><c r="B3" t="s"><v>8</v></c><c r="C3"><v>30</v></c><c r="D3" t="s"><v>9</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        $previewFile = new UploadedFile($xlsxPath, 'fleet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $preview = $this->actingAs($this->admin)->postJson(route('admin.predictive-analytics.preview-dataset'), [
            'dataset_file' => $previewFile,
        ]);
        $preview->assertStatus(200)->assertJson([
            'status' => 'success',
            'total_rows' => 2,
        ]);
        $this->assertEquals('XLSX-100', $preview->json('preview_rows.0.plate_number'));

        $uploadCopy = $xlsxPath.'.copy.xlsx';
        $this->tempPaths[] = $uploadCopy;
        copy($xlsxPath, $uploadCopy);
        $uploadFile = new UploadedFile($uploadCopy, 'fleet.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $uploadFile,
            'dataset_name' => 'Genuine XLSX Test',
            'source_type' => 'synthetic',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('ml_datasets', ['name' => 'Genuine XLSX Test', 'row_count' => 2]);
    }

    public function test_legacy_biff_xls_is_rejected_with_clear_message(): void
    {
        $xlsPath = tempnam(sys_get_temp_dir(), 'biff_xls_').'.xls';
        $this->tempPaths[] = $xlsPath;
        // OLE2 Compound Document (BIFF .xls) header bytes
        file_put_contents($xlsPath, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 504));

        $previewFile = new UploadedFile($xlsPath, 'legacy.xls', 'application/vnd.ms-excel', null, true);
        $preview = $this->actingAs($this->admin)->postJson(route('admin.predictive-analytics.preview-dataset'), [
            'dataset_file' => $previewFile,
        ]);
        $preview->assertStatus(422);
        $this->assertStringContainsString('Save as .xlsx or .csv', $preview->getContent());

        $uploadFile = new UploadedFile($xlsPath, 'legacy.xls', 'application/vnd.ms-excel', null, true);
        $upload = $this->actingAs($this->admin)->post(route('admin.predictive-analytics.upload'), [
            'dataset_file' => $uploadFile,
            'dataset_name' => 'Legacy XLS Rejected',
            'source_type' => 'synthetic',
        ]);
        $upload->assertSessionHasErrors('dataset_file');
        $this->assertNull(MlDataset::where('name', 'Legacy XLS Rejected')->first());
    }
}
