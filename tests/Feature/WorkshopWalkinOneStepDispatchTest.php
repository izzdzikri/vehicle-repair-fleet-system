<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopWalkinOneStepDispatchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_walkin_one_step_dispatch_matches_returning_vehicle_updates_mileage_and_creates_job_card(): void
    {
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active', 'name' => 'Zul Mechanic']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active', 'contact_no' => '012-444 5566']);
        $vehicle = Vehicle::factory()->create([
            'user_id' => $customer->id,
            'plate_number' => 'WKT 3456',
            'brand' => 'Proton',
            'model' => 'Saga',
            'year' => 2020,
            'mileage' => 62000,
        ]);

        // View renders returning vehicle directory and dispatch controls
        $this->actingAs($coordinator)
            ->get('/coordinator/appointments/walkin')
            ->assertStatus(200)
            ->assertSee('WKT 3456')
            ->assertSee('name="dispatch_now"', false)
            ->assertSee('name="odometer_in"', false);

        // Submit walk-in using space-insensitive lowercase plate + instant dispatch
        $res = $this->actingAs($coordinator)->post('/coordinator/appointments/walkin', [
            'walkin_name' => 'Encik Kamal',
            'walkin_contact' => '012-444 5566',
            'plate_number' => 'wkt3456',
            'odometer_in' => 68500,
            'service_type' => 'Oil Change',
            'date' => today()->toDateString(),
            'time' => '10:30',
            'notes' => 'Routine oil change + filter',
            'dispatch_now' => '1',
            'staff_id' => $mechanic->id,
        ]);

        // No duplicate vehicle created, mileage updated forward
        $this->assertSame(1, Vehicle::where('plate_number', 'WKT 3456')->count());
        $this->assertSame(68500, (int) $vehicle->fresh()->mileage);

        $appointment = Appointment::where('vehicle_id', $vehicle->id)
            ->where('is_walkin', true)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('confirmed', $appointment->status);

        $jobCard = JobCard::where('appointment_id', $appointment->id)->firstOrFail();
        $this->assertSame($vehicle->id, $jobCard->vehicle_id);
        $this->assertSame($mechanic->id, $jobCard->staff_id);
        $this->assertSame(68500, (int) $jobCard->odometer_in);
        $this->assertSame('received', $jobCard->current_stage);

        $res->assertRedirect('/coordinator/job-cards/'.$jobCard->id);
        $res->assertSessionHas('success');

        $this->assertTrue(
            Notification::where('user_id', $mechanic->id)
                ->where('url', '/staff/job-cards/'.$jobCard->id)
                ->exists()
        );
    }

    public function test_walkin_without_dispatch_now_creates_confirmed_appointment_only(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        $res = $this->actingAs($admin)->post('/admin/appointments/walkin', [
            'walkin_name' => 'Puan Aishah',
            'walkin_contact' => '017-222 3344',
            'plate_number' => 'JRT 8811',
            'brand' => 'Perodua',
            'model' => 'Myvi',
            'year' => 2022,
            'odometer_in' => 31000,
            'service_type' => 'Brake Service',
            'date' => today()->toDateString(),
            'time' => '11:00',
        ]);

        $vehicle = Vehicle::where('plate_number', 'JRT 8811')->firstOrFail();
        $this->assertSame(31000, (int) $vehicle->mileage);

        $appointment = Appointment::where('vehicle_id', $vehicle->id)->latest('id')->firstOrFail();
        $res->assertRedirect('/admin/appointments/'.$appointment->id);
        $this->assertNull(JobCard::where('appointment_id', $appointment->id)->first());
    }

    public function test_regular_staff_without_dispatch_permission_cannot_use_dispatch_now(): void
    {
        $staffNoPerm = User::factory()->create(['role' => 'staff', 'status' => 'active', 'permissions' => []]);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $this->actingAs($staffNoPerm)
            ->get('/staff/appointments/walkin')
            ->assertStatus(200)
            ->assertDontSee('name="dispatch_now"', false);

        // Forced POST with dispatch_now=1 is rejected with 403
        $this->actingAs($staffNoPerm)->post('/staff/appointments/walkin', [
            'walkin_name' => 'Test Walkin',
            'plate_number' => 'WZZ 9812',
            'service_type' => 'Oil Change',
            'date' => today()->toDateString(),
            'time' => '12:00',
            'dispatch_now' => '1',
            'staff_id' => $mechanic->id,
        ])->assertStatus(403);

        // Regular walk-in intake without dispatch_now still works for staff
        $this->actingAs($staffNoPerm)->post('/staff/appointments/walkin', [
            'walkin_name' => 'Test Walkin',
            'plate_number' => 'WZZ 9812',
            'service_type' => 'Oil Change',
            'date' => today()->toDateString(),
            'time' => '12:00',
        ])->assertRedirect('/staff/appointments/queue');
    }
}
