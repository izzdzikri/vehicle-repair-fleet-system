<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\LabourCharge;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopMalaysianBillingTest extends TestCase
{
    use DatabaseTransactions;

    public function test_invoice_generation_applies_discount_before_sst_and_sets_next_service_due_from_odometer(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active', 'contact_no' => '012-111 2233']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WMB 8500', 'mileage' => 80000]);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'odometer_in' => 85000,
            'current_stage' => 'completed',
        ]);
        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Major Service Package',
            'charge' => 200.00,
        ]);

        $res = $this->actingAs($admin)->post('/admin/invoices/generate', [
            'job_card_id' => $jobCard->id,
            'discount_amount' => 20.00,
            'discount_reason' => 'Regular customer',
            'tax_rate' => 8,
        ]);

        $invoice = Invoice::where('job_card_id', $jobCard->id)->firstOrFail();
        $res->assertRedirect("/admin/invoices/{$invoice->id}");

        $this->assertEquals(200.00, (float) $invoice->subtotal);
        $this->assertEquals(20.00, (float) $invoice->discount_amount);
        $this->assertSame('Regular customer', $invoice->discount_reason);
        $this->assertEquals(14.40, (float) $invoice->tax_amount); // (200 - 20) * 8%
        $this->assertEquals(194.40, (float) $invoice->total);
        $this->assertSame(95000, (int) $invoice->next_service_km);
        $this->assertNotNull($invoice->next_service_date);

        $this->actingAs($admin)
            ->get("/admin/invoices/{$invoice->id}")
            ->assertStatus(200)
            ->assertSee('85,000 km')
            ->assertSee('95,000 km')
            ->assertSee('Regular customer')
            ->assertSee('194.40');

        $pdfRes = $this->actingAs($admin)->get("/admin/invoices/{$invoice->id}/pdf");
        $pdfRes->assertStatus(200);
    }

    public function test_discount_exceeding_subtotal_is_rejected(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WMB 1000']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Basic Check',
            'charge' => 100.00,
        ]);

        $res = $this->actingAs($admin)->post('/admin/invoices/generate', [
            'job_card_id' => $jobCard->id,
            'discount_amount' => 500.00,
        ]);

        $res->assertRedirect();
        $res->assertSessionHas('error');
        $this->assertNull(Invoice::where('job_card_id', $jobCard->id)->first());
    }

    public function test_duitnow_qr_and_ewallet_payments_are_accepted_and_labeled(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WMB 2000']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        $invoice = Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => 'INV-DN-001',
            'customer_name' => $customer->name,
            'subtotal' => 150.00,
            'total' => 150.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin)->post("/admin/invoices/{$invoice->id}/payments", [
            'amount' => 100.00,
            'method' => 'duitnow_qr',
            'reference_no' => 'DNQR-9981',
        ])->assertRedirect()->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('partial', $invoice->status);
        $this->assertEquals(50.00, $invoice->balance);

        $this->actingAs($admin)->post("/admin/invoices/{$invoice->id}/payments", [
            'amount' => 50.00,
            'method' => 'ewallet',
            'reference_no' => 'TNG-4421',
        ])->assertRedirect()->assertSessionHas('success');

        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertEquals(0.00, $invoice->balance);

        $this->actingAs($admin)
            ->get("/admin/invoices/{$invoice->id}")
            ->assertStatus(200)
            ->assertSee('DuitNow QR')
            ->assertSee('E-Wallet (TnG / GrabPay)')
            ->assertSee('DNQR-9981')
            ->assertSee('TNG-4421');
    }

    public function test_unpaid_invoice_can_be_voided_and_reissued_for_same_job_card(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WMB 3000']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Brake Caliper Rebuild',
            'charge' => 300.00,
        ]);

        // Generate initial invoice
        $this->actingAs($admin)->post('/admin/invoices/generate', [
            'job_card_id' => $jobCard->id,
            'tax_rate' => 0,
        ])->assertRedirect();

        $invoice1 = Invoice::where('job_card_id', $jobCard->id)->firstOrFail();

        // Void unpaid invoice
        $this->actingAs($admin)->post("/admin/invoices/{$invoice1->id}/void", [
            'void_reason' => 'Wrong discount applied',
        ])->assertRedirect()->assertSessionHas('success');

        $invoice1->refresh();
        $this->assertSame('void', $invoice1->status);
        $this->assertSame('Wrong discount applied', $invoice1->void_reason);
        $this->assertNotNull($invoice1->voided_at);
        $this->assertSame(0.0, $invoice1->balance);

        // Cannot record payment on voided invoice
        $this->actingAs($admin)->post("/admin/invoices/{$invoice1->id}/payments", [
            'amount' => 10.00,
            'method' => 'cash',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertNull($jobCard->fresh()->invoice);

        // Re-issue corrected replacement invoice
        $this->actingAs($admin)->post('/admin/invoices/generate', [
            'job_card_id' => $jobCard->id,
            'discount_amount' => 30.00,
            'discount_reason' => 'Corrected corporate rebate',
            'tax_rate' => 0,
        ])->assertRedirect();

        $invoice2 = $jobCard->fresh()->invoice;
        $this->assertNotNull($invoice2);
        $this->assertNotSame($invoice1->id, $invoice2->id);
        $this->assertEquals(270.00, (float) $invoice2->total);
    }

    public function test_paid_or_partially_paid_invoice_cannot_be_voided_and_unauthorized_staff_blocked(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $staffNoPerm = User::factory()->create(['role' => 'staff', 'status' => 'active', 'permissions' => []]);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WMB 4000']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        $invoice = Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => 'INV-LOCK-001',
            'customer_name' => $customer->name,
            'subtotal' => 200.00,
            'total' => 200.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        // Staff without invoice.manage cannot void
        $this->actingAs($staffNoPerm)->post("/staff/invoices/{$invoice->id}/void", [
            'void_reason' => 'Unauthorized attempt',
        ])->assertRedirect()->assertSessionHas('error');
        $this->assertSame('unpaid', $invoice->fresh()->status);

        // Add partial payment
        Payment::create([
            'invoice_id' => $invoice->id,
            'amount' => 50.00,
            'method' => 'cash',
            'paid_at' => now(),
            'recorded_by' => $admin->id,
        ]);
        $invoice->recalculate();
        $this->assertSame('partial', $invoice->fresh()->status);

        // Even admin cannot void an invoice that has recorded payments
        $this->actingAs($admin)->post("/admin/invoices/{$invoice->id}/void", [
            'void_reason' => 'Trying to void paid invoice',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('partial', $invoice->fresh()->status);
    }
}
