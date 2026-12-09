<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopQuickSearchAndDispatchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_coordinator_can_view_create_form_and_dispatch_job_card_without_duplicates(): void
    {
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create([
            'user_id' => $customer->id,
            'plate_number' => 'JQA 7788',
        ]);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($coordinator)
            ->get('/coordinator/job-cards/create?appointment_id='.$appointment->id)
            ->assertStatus(200)
            ->assertSee('action="/coordinator/job-cards"', false)
            ->assertSee('JQA 7788');

        $response = $this->actingAs($coordinator)->post('/coordinator/job-cards', [
            'appointment_id' => $appointment->id,
            'staff_id' => $mechanic->id,
            'diagnosis' => 'Brake pad inspection',
        ]);

        $jobCard = JobCard::where('appointment_id', $appointment->id)->first();
        $this->assertNotNull($jobCard);
        $response->assertRedirect('/coordinator/job-cards/'.$jobCard->id);

        // Second dispatch attempt on the same appointment is blocked cleanly
        $duplicate = $this->actingAs($coordinator)->post('/coordinator/job-cards', [
            'appointment_id' => $appointment->id,
            'staff_id' => $mechanic->id,
        ]);
        $duplicate->assertRedirect();
        $duplicate->assertSessionHas('error');
        $this->assertSame(1, JobCard::where('appointment_id', $appointment->id)->count());
    }

    public function test_non_coordinator_roles_cannot_access_coordinator_job_card_dispatch(): void
    {
        $staff = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $individual = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $appointment = Appointment::factory()->create(['status' => 'confirmed']);

        $this->actingAs($staff)->get('/coordinator/job-cards/create')->assertStatus(403);
        $this->actingAs($individual)->get('/coordinator/job-cards/create')->assertStatus(403);

        $this->actingAs($staff)->post('/coordinator/job-cards', [
            'appointment_id' => $appointment->id,
            'staff_id' => $mechanic->id,
        ])->assertStatus(403);
    }

    public function test_admin_and_coordinator_quick_search_returns_role_appropriate_links(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'name' => 'Encik Farid', 'status' => 'active']);

        $vehicle = Vehicle::factory()->create([
            'user_id' => $customer->id,
            'plate_number' => 'JWB 4499',
        ]);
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
        $invoice = Invoice::create([
            'job_card_id' => $jobCard->id,
            'invoice_number' => 'INV-QS-4499',
            'customer_name' => $customer->name,
            'total' => 320.00,
            'amount_paid' => 0.00,
            'status' => 'unpaid',
        ]);

        // Short query (< 2 chars) returns empty groups
        $this->actingAs($admin)
            ->getJson('/quick-search?q=J')
            ->assertStatus(200)
            ->assertJson([
                'vehicles' => [],
                'job_cards' => [],
                'appointments' => [],
                'invoices' => [],
            ]);

        // Admin gets all 4 groups with /admin/... URLs
        $adminRes = $this->actingAs($admin)->getJson('/quick-search?q=JWB%204499');
        $adminRes->assertStatus(200);
        $this->assertSame('/admin/vehicles/'.$vehicle->id, $adminRes->json('vehicles.0.url'));
        $this->assertSame('/admin/job-cards/'.$jobCard->id, $adminRes->json('job_cards.0.url'));
        $this->assertSame('/admin/appointments/'.$appointment->id, $adminRes->json('appointments.0.url'));
        $this->assertSame('/admin/invoices/'.$invoice->id, $adminRes->json('invoices.0.url'));

        // Coordinator gets /coordinator/... URLs and no /vehicles/... URL
        $coordRes = $this->actingAs($coordinator)->getJson('/quick-search?q=JWB%204499');
        $coordRes->assertStatus(200);
        $this->assertSame([], $coordRes->json('vehicles'));
        $this->assertSame('/coordinator/job-cards/'.$jobCard->id, $coordRes->json('job_cards.0.url'));
        $this->assertSame('/coordinator/appointments/'.$appointment->id, $coordRes->json('appointments.0.url'));
        $this->assertSame('/coordinator/invoices/'.$invoice->id, $coordRes->json('invoices.0.url'));
    }

    public function test_quick_search_enforces_strict_tenant_and_owner_isolation(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $picA = User::factory()->create(['role' => 'corporate', 'company_id' => $companyA->id, 'pic_role' => 'primary', 'status' => 'active']);
        $picB = User::factory()->create(['role' => 'corporate', 'company_id' => $companyB->id, 'pic_role' => 'primary', 'status' => 'active']);
        $unassignedCorp = User::factory()->create(['role' => 'corporate', 'company_id' => null, 'pic_role' => 'primary', 'status' => 'active']);

        $indA = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $indB = User::factory()->create(['role' => 'individual', 'status' => 'active']);

        $vehCorpB = Vehicle::factory()->create(['user_id' => $picB->id, 'plate_number' => 'CORP 9901']);
        $vehIndB = Vehicle::factory()->create(['user_id' => $indB->id, 'plate_number' => 'PRIV 8802']);
        $vehIndA = Vehicle::factory()->create(['user_id' => $indA->id, 'plate_number' => 'PRIV 1101']);

        Appointment::factory()->create(['user_id' => $picB->id, 'vehicle_id' => $vehCorpB->id, 'status' => 'confirmed']);
        Appointment::factory()->create(['user_id' => $indB->id, 'vehicle_id' => $vehIndB->id, 'status' => 'confirmed']);

        // Guest blocked
        $this->get('/quick-search?q=CORP')->assertRedirect('/login');

        // Corporate PIC A cannot see Company B's plate
        $this->actingAs($picA)
            ->getJson('/quick-search?q=CORP%209901')
            ->assertStatus(200)
            ->assertJson([
                'vehicles' => [],
                'job_cards' => [],
                'appointments' => [],
                'invoices' => [],
            ]);

        // Unassigned corporate user receives empty results
        $this->actingAs($unassignedCorp)
            ->getJson('/quick-search?q=CORP')
            ->assertStatus(200)
            ->assertJson(['vehicles' => [], 'appointments' => [], 'invoices' => []]);

        // Individual A cannot see Individual B's plate, only their own
        $this->actingAs($indA)
            ->getJson('/quick-search?q=PRIV%208802')
            ->assertStatus(200)
            ->assertJson(['vehicles' => [], 'appointments' => [], 'invoices' => []]);

        $ownRes = $this->actingAs($indA)->getJson('/quick-search?q=PRIV%201101');
        $ownRes->assertStatus(200);
        $this->assertSame('/customer/vehicles/'.$vehIndA->id, $ownRes->json('vehicles.0.url'));
    }
}
