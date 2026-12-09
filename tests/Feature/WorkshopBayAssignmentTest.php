<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopBayAssignmentTest extends TestCase
{
    use DatabaseTransactions;

    public function test_job_card_creation_and_walkin_dispatch_persist_bay_and_render_on_board_and_schedule(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active', 'name' => 'Bay Mech']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'BAY 1001']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);

        // 1) Admin creates job card with bay_number
        $this->actingAs($admin)->post('/admin/job-cards', [
            'appointment_id' => $appointment->id,
            'staff_id' => $mechanic->id,
            'bay_number' => 'Bay 1 — Hydraulic Lift A',
        ])->assertRedirect('/admin/job-cards');

        $jobCard = JobCard::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame('Bay 1 — Hydraulic Lift A', $jobCard->bay_number);

        $this->actingAs($admin)
            ->get("/admin/job-cards/{$jobCard->id}")
            ->assertStatus(200)
            ->assertSee('Bay 1 — Hydraulic Lift A');

        $this->actingAs($admin)
            ->get('/admin/job-cards/board')
            ->assertStatus(200)
            ->assertSee('Bay 1 — Hydraulic Lift A');

        $this->actingAs($admin)
            ->get('/admin/job-cards/schedule')
            ->assertStatus(200)
            ->assertSee('Live Workshop Bay Occupancy')
            ->assertSee('BAY 1001')
            ->assertSee('Bay 1 — Hydraulic Lift A');

        // 2) Coordinator walk-in 1-step dispatch also persists bay_number
        $this->actingAs($coordinator)->post('/coordinator/appointments/walkin', [
            'walkin_name' => 'Encik Haris',
            'plate_number' => 'BAY 3003',
            'brand' => 'Honda',
            'model' => 'City',
            'year' => 2021,
            'service_type' => 'Oil Change',
            'date' => today()->toDateString(),
            'time' => '14:00',
            'dispatch_now' => '1',
            'staff_id' => $mechanic->id,
            'bay_number' => 'Bay 3 — Express Service',
        ])->assertRedirect();

        $walkinVehicle = Vehicle::where('plate_number', 'BAY 3003')->firstOrFail();
        $walkinCard = JobCard::where('vehicle_id', $walkinVehicle->id)->latest('id')->firstOrFail();
        $this->assertSame('Bay 3 — Express Service', $walkinCard->bay_number);
    }

    public function test_mechanic_can_reassign_bay_mid_job(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'BAY 4004']);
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
            'bay_number' => 'Bay 1 — Hydraulic Lift A',
        ]);

        $this->actingAs($mechanic)->post("/staff/job-cards/{$jobCard->id}/symptoms", [
            'diagnosis' => 'Move to alignment rack after suspension bushing swap',
            'bay_number' => 'Bay 4 — Alignment & Tyres',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('Bay 4 — Alignment & Tyres', $jobCard->fresh()->bay_number);

        $this->actingAs($mechanic)
            ->get("/staff/job-cards/{$jobCard->id}")
            ->assertStatus(200)
            ->assertSee('Bay 4 — Alignment & Tyres');
    }

    public function test_completing_job_card_frees_bay_on_schedule_occupancy(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'BAY 2002']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'quality_check',
            'bay_number' => 'Bay 2 — Hydraulic Lift B',
        ]);

        // Occupied while active
        $this->actingAs($admin)
            ->get('/admin/job-cards/schedule')
            ->assertStatus(200)
            ->assertSee('BAY 2002');

        // Advance to completed frees bay on schedule
        $this->actingAs($admin)
            ->patch("/admin/job-cards/{$jobCard->id}/stage", [
                'current_stage' => 'completed',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get('/admin/job-cards/schedule')
            ->assertStatus(200)
            ->assertDontSee('BAY 2002');
    }
}
