<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobCardPart;
use App\Models\JobType;
use App\Models\LabourCharge;
use App\Models\SparePart;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopProfitAndArAgingReportTest extends TestCase
{
    use DatabaseTransactions;

    private function makeCompletedJobCard(User $admin): JobCard
    {
        $vehicle = Vehicle::firstOrFail();
        $staff = User::where('role', 'staff')->first() ?? $admin;
        $jobType = JobType::first();

        $appointment = Appointment::create([
            'user_id' => $vehicle->user_id ?? $admin->id,
            'vehicle_id' => $vehicle->id,
            'date' => now()->toDateString(),
            'time' => '09:00',
            'service_type' => $jobType?->name ?? 'General Service',
            'status' => 'completed',
        ]);

        return JobCard::create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $staff->id,
            'job_type_id' => $jobType?->id,
            'current_stage' => 'completed',
            'total_cost' => 420.00,
            'completed_at' => now(),
        ]);
    }

    private function makeOpenInvoice(User $admin, string $number, string $status, ?string $dueDate, float $total = 300.00, float $paid = 0.00): Invoice
    {
        $jobCard = $this->makeCompletedJobCard($admin);

        return Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => $number,
            'customer_name' => 'Test Fleet Customer',
            'subtotal' => $total,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => $total,
            'amount_paid' => $paid,
            'status' => $status,
            'due_date' => $dueDate,
            'generated_by' => $admin->id,
        ]);
    }

    public function test_job_card_part_snapshots_cost_price_at_time_of_usage(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $jobCard = JobCard::where('current_stage', '!=', 'completed')->firstOrFail();
        $part = SparePart::create([
            'name' => 'Snapshot Coil Pack',
            'brand' => 'Bosch',
            'part_number' => 'TST-SNAP-'.uniqid(),
            'category' => 'Electrical',
            'unit_price' => 100.00,
            'cost_price' => 40.00,
            'stock' => 10,
            'min_stock' => 2,
        ]);

        $this->post("/admin/job-cards/{$jobCard->id}/parts", [
            'spare_part_id' => $part->id,
            'quantity' => 2,
        ])->assertSessionHas('success');

        $line = JobCardPart::where('job_card_id', $jobCard->id)
            ->where('spare_part_id', $part->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertEquals(40.00, (float) $line->unit_cost);

        // Changing catalog cost later must not mutate historical job card cost snapshot
        $part->update(['cost_price' => 55.00]);
        $this->assertEquals(40.00, (float) $line->fresh()->unit_cost);
    }

    public function test_reports_displays_profitability_and_ar_aging_buckets(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $part = SparePart::create([
            'name' => 'Alternator Assembly',
            'brand' => 'Denso',
            'part_number' => 'TST-PNL-'.uniqid(),
            'category' => 'Electrical',
            'unit_price' => 150.00,
            'cost_price' => 90.00,
            'stock' => 8,
            'min_stock' => 2,
        ]);

        $jc = $this->makeCompletedJobCard($admin);

        JobCardPart::create([
            'job_card_id' => $jc->id,
            'spare_part_id' => $part->id,
            'quantity' => 2,
            'unit_price' => 150.00,
            'unit_cost' => 90.00,
        ]);

        LabourCharge::create([
            'job_card_id' => $jc->id,
            'description' => 'Alternator installation',
            'charge' => 120.00,
        ]);

        $uniq = strtoupper(substr(uniqid(), -5));
        $invCurrent = $this->makeOpenInvoice($admin, "INV-TST-CUR-{$uniq}", 'unpaid', now()->addDays(10)->toDateString(), 200.00, 0);
        $inv15 = $this->makeOpenInvoice($admin, "INV-TST-15D-{$uniq}", 'unpaid', now()->subDays(15)->toDateString(), 350.00, 50.00);
        $inv45 = $this->makeOpenInvoice($admin, "INV-TST-45D-{$uniq}", 'partial', now()->subDays(45)->toDateString(), 500.00, 100.00);
        $inv75 = $this->makeOpenInvoice($admin, "INV-TST-75D-{$uniq}", 'unpaid', now()->subDays(75)->toDateString(), 600.00, 0);
        $invVoid = $this->makeOpenInvoice($admin, "INV-TST-VOID-{$uniq}", 'void', now()->subDays(90)->toDateString(), 999.00, 0);

        $response = $this->get('/admin/reports?period=30days');

        $response->assertStatus(200);
        $response->assertSee('Profit & Loss Breakdown');
        $response->assertSee('Parts COGS');
        $response->assertSee('Accounts Receivable Aging');
        $response->assertSee($inv15->invoice_number);
        $response->assertSee($inv45->invoice_number);
        $response->assertSee($inv75->invoice_number);
        $response->assertDontSee($invVoid->invoice_number);
        $this->assertNotNull($invCurrent->id);
    }

    public function test_ar_aging_inventory_and_summary_csv_exports_include_new_financial_columns(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        SparePart::create([
            'name' => 'CSV Margin Test Filter',
            'brand' => 'Bosch',
            'part_number' => 'TST-CSV-'.uniqid(),
            'category' => 'Filters',
            'unit_price' => 80.00,
            'cost_price' => 48.00,
            'stock' => 5,
            'min_stock' => 2,
        ]);

        $uniq = strtoupper(substr(uniqid(), -5));
        $inv75 = $this->makeOpenInvoice($admin, "INV-CSV-75D-{$uniq}", 'unpaid', now()->subDays(75)->toDateString(), 420.00, 0);

        $arResp = $this->get('/admin/reports/export?type=ar_aging');
        $arResp->assertStatus(200);
        $arCsv = $arResp->streamedContent();
        $this->assertStringContainsString('Aging Bucket', $arCsv);
        $this->assertStringContainsString('Days Overdue', $arCsv);
        $this->assertStringContainsString($inv75->invoice_number, $arCsv);

        $invResp = $this->get('/admin/reports/export?type=inventory');
        $invResp->assertStatus(200);
        $invCsv = $invResp->streamedContent();
        $this->assertStringContainsString('Cost Price (RM)', $invCsv);
        $this->assertStringContainsString('Gross Margin (%)', $invCsv);

        $sumResp = $this->get('/admin/reports/export?type=summary&period=30days');
        $sumResp->assertStatus(200);
        $sumCsv = $sumResp->streamedContent();
        $this->assertStringContainsString('PROFITABILITY (PARTS COGS & MARGIN)', $sumCsv);
        $this->assertStringContainsString('ACCOUNTS RECEIVABLE AGING', $sumCsv);
    }
}
