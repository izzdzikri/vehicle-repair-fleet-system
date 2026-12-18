<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\JobType;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CorporateBatchSettlementTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array{company: Company, rep: User, vehicle: Vehicle}
     */
    private function makeCompanyWithVehicle(): array
    {
        $uniq = substr(uniqid(), -6);
        $company = Company::create([
            'name' => "Mega Fleet Logistics {$uniq} Sdn Bhd",
            'registration_no' => "202601{$uniq}",
            'person_in_charge' => 'Encik Hafiz',
            'phone' => '0123456789',
            'email' => "billing.{$uniq}@megafleet.test",
            'address' => 'Kluang Industrial Park',
        ]);

        $rep = User::create([
            'name' => "Hafiz PIC {$uniq}",
            'email' => "pic.{$uniq}@megafleet.test",
            'password' => Hash::make('password123'),
            'role' => 'corporate',
            'company_id' => $company->id,
            'status' => 'active',
        ]);

        $vehicle = Vehicle::create([
            'user_id' => $rep->id,
            'plate_number' => 'JMF'.strtoupper($uniq),
            'brand' => 'Hino',
            'model' => '300 Series',
            'year' => 2023,
            'mileage' => 45000,
        ]);

        return ['company' => $company, 'rep' => $rep, 'vehicle' => $vehicle];
    }

    private function makeCompanyInvoice(
        User $admin,
        User $owner,
        Vehicle $vehicle,
        string $number,
        string $status,
        float $total,
        ?string $dueDate = null,
    ): Invoice {
        $jobType = JobType::first();

        $appt = Appointment::create([
            'user_id' => $owner->id,
            'vehicle_id' => $vehicle->id,
            'date' => now()->toDateString(),
            'time' => '09:00',
            'service_type' => $jobType?->name ?? 'Fleet Service',
            'status' => 'completed',
        ]);

        $jc = JobCard::create([
            'appointment_id' => $appt->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $admin->id,
            'job_type_id' => $jobType?->id,
            'current_stage' => 'completed',
            'total_cost' => $total,
            'completed_at' => now(),
        ]);

        return Invoice::create([
            'job_card_id' => $jc->id,
            'invoice_number' => $number,
            'customer_name' => $owner->name,
            'subtotal' => $total,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => $total,
            'amount_paid' => 0,
            'status' => $status,
            'due_date' => $dueDate ?? now()->addDays(14)->toDateString(),
            'generated_by' => $admin->id,
        ]);
    }

    public function test_admin_company_detail_displays_fleet_vehicles_billing_summary_and_downloads_statement_pdf(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $setup = $this->makeCompanyWithVehicle();
        $inv = $this->makeCompanyInvoice(
            $admin,
            $setup['rep'],
            $setup['vehicle'],
            'INV-CRP-'.uniqid(),
            'unpaid',
            450.00
        );

        $this->actingAs($admin)
            ->get("/admin/companies/{$setup['company']->id}")
            ->assertStatus(200)
            ->assertSee($setup['company']->name)
            ->assertSee($setup['vehicle']->plate_number)
            ->assertSee($inv->invoice_number)
            ->assertSee('Record Batch Payment');

        $pdfResponse = $this->actingAs($admin)
            ->get("/admin/companies/{$setup['company']->id}/statement-pdf");

        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
    }

    public function test_batch_payment_settles_multiple_company_invoices_in_full_and_logs_activity(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $setup = $this->makeCompanyWithVehicle();

        $inv1 = $this->makeCompanyInvoice($admin, $setup['rep'], $setup['vehicle'], 'INV-B1-'.uniqid(), 'unpaid', 250.00);
        $inv2 = $this->makeCompanyInvoice($admin, $setup['rep'], $setup['vehicle'], 'INV-B2-'.uniqid(), 'unpaid', 350.00);

        $this->actingAs($admin)
            ->post("/admin/companies/{$setup['company']->id}/batch-payment", [
                'invoice_ids' => [$inv1->id, $inv2->id],
                'method' => 'bank_transfer',
                'reference_no' => 'IBG-2026-991',
            ])
            ->assertSessionHas('success');

        $inv1->refresh();
        $inv2->refresh();

        $this->assertEquals('paid', $inv1->status);
        $this->assertEquals(0.0, $inv1->balance);
        $this->assertEquals('paid', $inv2->status);
        $this->assertEquals(0.0, $inv2->balance);

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $inv1->id,
            'amount' => 250.00,
            'method' => 'bank_transfer',
            'reference_no' => 'IBG-2026-991',
        ]);
        $this->assertDatabaseHas('payments', [
            'invoice_id' => $inv2->id,
            'amount' => 350.00,
            'method' => 'bank_transfer',
            'reference_no' => 'IBG-2026-991',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'company.batch_payment',
            'subject_id' => $setup['company']->id,
        ]);
    }

    public function test_batch_payment_supports_fifo_lump_sum_partial_allocation_and_blocks_overpayment(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $setup = $this->makeCompanyWithVehicle();

        $older = $this->makeCompanyInvoice(
            $admin,
            $setup['rep'],
            $setup['vehicle'],
            'INV-OLD-'.uniqid(),
            'unpaid',
            200.00,
            now()->subDays(30)->toDateString()
        );
        $newer = $this->makeCompanyInvoice(
            $admin,
            $setup['rep'],
            $setup['vehicle'],
            'INV-NEW-'.uniqid(),
            'unpaid',
            300.00,
            now()->subDays(5)->toDateString()
        );

        // Overpayment (> RM 500) must be blocked cleanly
        $this->actingAs($admin)
            ->post("/admin/companies/{$setup['company']->id}/batch-payment", [
                'invoice_ids' => [$older->id, $newer->id],
                'method' => 'bank_transfer',
                'amount' => 600.00,
            ])
            ->assertSessionHas('error');

        $this->assertEquals('unpaid', $older->fresh()->status);
        $this->assertEquals('unpaid', $newer->fresh()->status);

        // Partial lump sum (RM 320) clears older (RM 200) and allocates RM 120 to newer
        $this->actingAs($admin)
            ->post("/admin/companies/{$setup['company']->id}/batch-payment", [
                'invoice_ids' => [$older->id, $newer->id],
                'method' => 'duitnow_qr',
                'amount' => 320.00,
                'reference_no' => 'DN-320',
            ])
            ->assertSessionHas('success');

        $older->refresh();
        $newer->refresh();

        $this->assertEquals('paid', $older->status);
        $this->assertEquals(200.00, (float) $older->amount_paid);
        $this->assertEquals('partial', $newer->status);
        $this->assertEquals(120.00, (float) $newer->amount_paid);
        $this->assertEquals(180.00, $newer->balance);
    }

    public function test_batch_payment_blocks_cross_company_invoice_idor_and_void_invoices(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $companyA = $this->makeCompanyWithVehicle();
        $companyB = $this->makeCompanyWithVehicle();

        $foreignInvoice = $this->makeCompanyInvoice(
            $admin,
            $companyB['rep'],
            $companyB['vehicle'],
            'INV-FOR-'.uniqid(),
            'unpaid',
            400.00
        );

        $voidInvoice = $this->makeCompanyInvoice(
            $admin,
            $companyA['rep'],
            $companyA['vehicle'],
            'INV-VOID-'.uniqid(),
            'void',
            150.00
        );

        // Cross-company invoice rejected
        $this->actingAs($admin)
            ->post("/admin/companies/{$companyA['company']->id}/batch-payment", [
                'invoice_ids' => [$foreignInvoice->id],
                'method' => 'cash',
            ])
            ->assertSessionHas('error');

        $this->assertEquals(0, Payment::where('invoice_id', $foreignInvoice->id)->count());

        // Void invoice rejected
        $this->actingAs($admin)
            ->post("/admin/companies/{$companyA['company']->id}/batch-payment", [
                'invoice_ids' => [$voidInvoice->id],
                'method' => 'cash',
            ])
            ->assertSessionHas('error');

        $this->assertEquals(0, Payment::where('invoice_id', $voidInvoice->id)->count());
    }
}
