<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class AdminAppointmentTreeViewTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_appointments_defaults_to_date_and_lifecycle_tree_view_with_slot_counts_and_nested_children(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $staff = User::where('role', 'staff')->where('status', 'active')->firstOrFail();
        $vehicle = Vehicle::firstOrFail();
        $dailyCapacity = (int) Setting::get('daily_appointment_capacity', 20);

        $todayApt = Appointment::create([
            'vehicle_id' => $vehicle->id,
            'date' => today()->toDateString(),
            'time' => '09:30:00',
            'service_type' => 'Tree View Diagnostic Check',
            'status' => 'confirmed',
            'is_walkin' => true,
            'walkin_name' => 'Tree Walkin Customer',
            'walkin_contact' => '012-3456789',
        ]);

        $jobCard = JobCard::create([
            'appointment_id' => $todayApt->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $staff->id,
            'current_stage' => 'repairing',
            'bay_number' => 'Bay 3 — Express Service',
            'total_cost' => 350.00,
        ]);

        $invNumber = 'INV-TREE-'.uniqid();
        $invoice = Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => $invNumber,
            'customer_name' => 'Tree Walkin Customer',
            'subtotal' => 350.00,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 350.00,
            'amount_paid' => 0,
            'status' => 'unpaid',
            'due_date' => today()->addDays(7)->toDateString(),
            'generated_by' => $admin->id,
        ]);

        $upcomingApt = Appointment::create([
            'vehicle_id' => $vehicle->id,
            'date' => today()->addDays(2)->toDateString(),
            'time' => '14:00:00',
            'service_type' => 'Upcoming Scheduled Service',
            'status' => 'pending',
            'is_walkin' => true,
            'walkin_name' => 'Upcoming Client',
        ]);

        $response = $this->actingAs($admin)->get('/admin/appointments');

        $response->assertStatus(200);
        $response->assertSee('Lifecycle Hierarchy:');
        $response->assertSee('Today');
        $response->assertSee('Upcoming Schedule');
        $response->assertSee("/ {$dailyCapacity} slots");
        $response->assertSee('Tree View Diagnostic Check');
        $response->assertSee("Job Card #{$jobCard->id}");
        $response->assertSee('Repairing');
        $response->assertSee('Bay 3');
        $response->assertSee($staff->name);
        $response->assertSee($invNumber);
        $response->assertSee("/admin/invoices/{$invoice->id}");
        $response->assertSee("/admin/job-cards/{$jobCard->id}");
        $response->assertSee('Upcoming Scheduled Service');
        $response->assertSee('No Job Card created yet');
    }

    public function test_admin_can_toggle_between_tree_and_table_views_preserving_filters(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $this->actingAs($admin);

        $tableRes = $this->get('/admin/appointments?view=table&status=confirmed');
        $tableRes->assertStatus(200);
        $tableRes->assertSee('Customer / Contact');
        $tableRes->assertDontSee('Lifecycle Hierarchy:');

        $treeRes = $this->get('/admin/appointments?view=tree&status=confirmed');
        $treeRes->assertStatus(200);
        $treeRes->assertSee('Lifecycle Hierarchy:');
    }

    public function test_coordinator_appointments_tree_uses_coordinator_prefixed_links(): void
    {
        $coordinator = User::where('role', 'coordinator')->firstOrFail();
        $staff = User::where('role', 'staff')->where('status', 'active')->firstOrFail();
        $vehicle = Vehicle::firstOrFail();

        $apt = Appointment::create([
            'vehicle_id' => $vehicle->id,
            'date' => today()->toDateString(),
            'time' => '11:00:00',
            'service_type' => 'Coordinator Tree Service',
            'status' => 'confirmed',
            'is_walkin' => true,
            'walkin_name' => 'Coord Walkin',
        ]);

        $jobCard = JobCard::create([
            'appointment_id' => $apt->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $staff->id,
            'current_stage' => 'diagnosing',
            'total_cost' => 180.00,
        ]);

        $invoice = Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => 'INV-COORD-'.uniqid(),
            'customer_name' => 'Coord Walkin',
            'subtotal' => 180.00,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'total' => 180.00,
            'amount_paid' => 180.00,
            'status' => 'paid',
            'due_date' => today()->toDateString(),
            'generated_by' => $coordinator->id,
        ]);

        $response = $this->actingAs($coordinator)->get('/coordinator/appointments');

        $response->assertStatus(200);
        $response->assertSee('Lifecycle Hierarchy:');
        $response->assertSee("/coordinator/job-cards/{$jobCard->id}");
        $response->assertSee("/coordinator/invoices/{$invoice->id}");
        $response->assertDontSee('/admin/appointments/capacity');
    }

    public function test_customer_and_corporate_appointments_remain_scoped_and_functional(): void
    {
        $individual = User::where('role', 'individual')->firstOrFail();
        $this->actingAs($individual)
            ->get('/customer/appointments')
            ->assertStatus(200)
            ->assertDontSee('/admin/appointments/capacity')
            ->assertDontSee('Lifecycle Hierarchy:');

        $corporate = User::where('role', 'corporate')->firstOrFail();
        $this->actingAs($corporate)
            ->get('/client/appointments')
            ->assertStatus(200)
            ->assertDontSee('/admin/appointments/capacity')
            ->assertDontSee('Lifecycle Hierarchy:');
    }
}
