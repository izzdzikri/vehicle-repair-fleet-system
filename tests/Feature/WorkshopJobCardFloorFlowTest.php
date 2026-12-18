<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\LabourCharge;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopJobCardFloorFlowTest extends TestCase
{
    use DatabaseTransactions;

    public function test_technician_diagnosis_persists_when_saving_symptoms(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WAA 1122']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'diagnosing',
        ]);

        $response = $this->actingAs($mechanic)->post('/staff/job-cards/'.$jobCard->id.'/symptoms', [
            'diagnosis' => 'Worn front brake pads and glazed rotors',
            'symptoms' => ['Squeaking / grinding brakes'],
            'technician_notes' => 'Recommend replacing front brake pads.',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertSame('Worn front brake pads and glazed rotors', $jobCard->diagnosis);
        $this->assertSame(['Squeaking / grinding brakes'], $jobCard->symptoms);
        $this->assertSame('Recommend replacing front brake pads.', $jobCard->technician_notes);

        $this->actingAs($mechanic)
            ->get('/staff/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('Worn front brake pads and glazed rotors')
            ->assertSee('Advance to Awaiting approval');
    }

    public function test_completed_job_card_shows_generate_invoice_cta_and_switches_to_view_invoice(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanicNoPerm = User::factory()->create(['role' => 'staff', 'status' => 'active', 'permissions' => []]);
        $billerStaff = User::factory()->create(['role' => 'staff', 'status' => 'active', 'permissions' => ['invoice.manage']]);
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'VBC 3344']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'completed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanicNoPerm->id,
            'current_stage' => 'completed',
        ]);

        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Full Inspection',
            'charge' => 120.00,
        ]);

        // Admin & biller staff see Generate Invoice; coordinator & mechanic without permission do not
        $this->actingAs($admin)
            ->get('/admin/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('action="/admin/invoices/generate"', false)
            ->assertSee('Generate Invoice')
            ->assertSee('Print Job Sheet');

        $this->actingAs($billerStaff)
            ->get('/staff/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('action="/staff/invoices/generate"', false)
            ->assertSee('Generate Invoice');

        $this->actingAs($mechanicNoPerm)
            ->get('/staff/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertDontSee('Generate Invoice');

        $this->actingAs($coordinator)
            ->get('/coordinator/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertDontSee('Generate Invoice');

        // Generate invoice via admin endpoint
        $this->actingAs($admin)->post('/admin/invoices/generate', [
            'job_card_id' => $jobCard->id,
            'tax_rate' => 0,
            'due_date' => now()->addDays(14)->toDateString(),
        ])->assertRedirect();

        $invoice = Invoice::where('job_card_id', $jobCard->id)->firstOrFail();

        // After invoice exists, CTA switches to View Invoice link
        $this->actingAs($admin)
            ->get('/admin/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('/admin/invoices/'.$invoice->id)
            ->assertSee('View Invoice #'.$invoice->invoice_number)
            ->assertDontSee('Generate Invoice');
    }

    public function test_job_card_allows_custom_adhoc_labour_description(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'JKK 5566']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'repairing',
        ]);

        $this->actingAs($mechanic)
            ->get('/staff/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('+ Custom / Ad-hoc Labour...');

        $this->actingAs($mechanic)->post('/staff/job-cards/'.$jobCard->id.'/labour', [
            'description' => 'Seized exhaust stud extraction',
            'charge' => 85.00,
            'remark' => '45 mins torch removal',
        ])->assertRedirect();

        $this->assertDatabaseHas('labour_charges', [
            'job_card_id' => $jobCard->id,
            'description' => 'Seized exhaust stud extraction',
            'charge' => 85.00,
        ]);

        $this->actingAs($mechanic)
            ->get('/staff/job-cards/'.$jobCard->id)
            ->assertStatus(200)
            ->assertSee('Seized exhaust stud extraction')
            ->assertSee('85.00');
    }

    public function test_job_card_and_invoice_render_whatsapp_link_with_malaysian_country_code(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        // 1) Walk-in local format: 012-345 6789 -> 60123456789
        $walkinCustomer = User::factory()->create(['role' => 'individual', 'status' => 'active', 'contact_no' => null]);
        $walkinVehicle = Vehicle::factory()->create(['user_id' => $walkinCustomer->id, 'plate_number' => 'WXX 7788']);
        $walkinAppt = Appointment::factory()->create([
            'user_id' => $walkinCustomer->id,
            'vehicle_id' => $walkinVehicle->id,
            'is_walkin' => true,
            'walkin_name' => 'Ah Chong',
            'walkin_contact' => '012-345 6789',
            'status' => 'completed',
        ]);
        $walkinJobCard = JobCard::factory()->create([
            'appointment_id' => $walkinAppt->id,
            'vehicle_id' => $walkinVehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        $walkinInvoice = Invoice::create([
            'job_card_id' => $walkinJobCard->id,
            'invoice_number' => 'INV-WA-001',
            'customer_name' => 'Ah Chong',
            'total' => 250.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        $this->actingAs($admin)
            ->get('/admin/job-cards/'.$walkinJobCard->id)
            ->assertStatus(200)
            ->assertSee('https://wa.me/60123456789?text=', false)
            ->assertSee('WhatsApp Customer');

        $this->actingAs($admin)
            ->get('/admin/invoices/'.$walkinInvoice->id)
            ->assertStatus(200)
            ->assertSee('https://wa.me/60123456789?text=', false)
            ->assertSee('WhatsApp Customer');

        // 2) Registered customer +60 format, plus customer role must not see WhatsApp button
        $regCustomer = User::factory()->create(['role' => 'individual', 'status' => 'active', 'contact_no' => '+60198765432']);
        $regVehicle = Vehicle::factory()->create(['user_id' => $regCustomer->id, 'plate_number' => 'PQR 9900']);
        $regAppt = Appointment::factory()->create([
            'user_id' => $regCustomer->id,
            'vehicle_id' => $regVehicle->id,
            'status' => 'completed',
        ]);
        $regJobCard = JobCard::factory()->create([
            'appointment_id' => $regAppt->id,
            'vehicle_id' => $regVehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'completed',
        ]);
        $regInvoice = Invoice::create([
            'job_card_id' => $regJobCard->id,
            'invoice_number' => 'INV-WA-002',
            'customer_name' => $regCustomer->name,
            'total' => 180.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        $this->actingAs($mechanic)
            ->get('/staff/job-cards/'.$regJobCard->id)
            ->assertStatus(200)
            ->assertSee('https://wa.me/60198765432?text=', false);

        $this->actingAs($coordinator)
            ->get('/coordinator/invoices/'.$regInvoice->id)
            ->assertStatus(200)
            ->assertSee('https://wa.me/60198765432?text=', false);

        $this->actingAs($regCustomer)
            ->get('/customer/invoices/'.$regInvoice->id)
            ->assertStatus(200)
            ->assertDontSee('WhatsApp Customer');
    }
}
