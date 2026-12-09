<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopAppointmentsExplorerTest extends TestCase
{
    use DatabaseTransactions;

    public function test_admin_and_coordinator_can_browse_explorer_folders_types_months_and_sorting(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $coordinator = User::where('role', 'coordinator')->firstOrFail();
        $corporate = User::where('role', 'corporate')->whereNotNull('company_id')->firstOrFail();
        $individual = User::where('role', 'individual')->firstOrFail();

        $suffix = strtoupper(substr(uniqid(), -4));

        $corpVehicle = Vehicle::create([
            'user_id' => $corporate->id,
            'plate_number' => 'XCP '.$suffix,
            'brand' => 'Hino',
            'model' => '300 Series',
            'year' => 2023,
            'mileage' => 45000,
        ]);

        $indivVehicle = Vehicle::create([
            'user_id' => $individual->id,
            'plate_number' => 'XIN '.$suffix,
            'brand' => 'Toyota',
            'model' => 'Vios',
            'year' => 2022,
            'mileage' => 32000,
        ]);

        $walkinVehicle = Vehicle::create([
            'user_id' => $individual->id,
            'plate_number' => 'XWK '.$suffix,
            'brand' => 'Perodua',
            'model' => 'Myvi',
            'year' => 2021,
            'mileage' => 61000,
        ]);

        $todayStr = today()->toDateString();
        $upcomingDate = today()->addDays(10);
        $pastDate = today()->subMonths(2)->startOfMonth()->addDays(5);

        $walkinToday = Appointment::create([
            'user_id' => null,
            'vehicle_id' => $walkinVehicle->id,
            'date' => $todayStr,
            'time' => '09:30:00',
            'service_type' => 'Explorer Walkin Battery Check',
            'status' => 'pending',
            'is_walkin' => true,
            'walkin_name' => 'Walkin Explorer Test',
            'walkin_contact' => '012-1112223',
        ]);

        $corpUpcoming = Appointment::create([
            'user_id' => $corporate->id,
            'vehicle_id' => $corpVehicle->id,
            'date' => $upcomingDate->toDateString(),
            'time' => '11:00:00',
            'service_type' => 'Explorer Fleet Brake Overhaul',
            'status' => 'confirmed',
            'is_walkin' => false,
        ]);

        $indivPast = Appointment::create([
            'user_id' => $individual->id,
            'vehicle_id' => $indivVehicle->id,
            'date' => $pastDate->toDateString(),
            'time' => '15:00:00',
            'service_type' => 'Explorer Past Aircond Flush',
            'status' => 'completed',
            'is_walkin' => false,
        ]);

        // Base explorer views for admin and coordinator
        $this->actingAs($admin)
            ->get('/admin/appointments')
            ->assertStatus(200)
            ->assertSee('Appointments Explorer')
            ->assertSee($walkinVehicle->plate_number);

        $this->actingAs($coordinator)
            ->get('/coordinator/appointments')
            ->assertStatus(200)
            ->assertSee('Appointments Explorer')
            ->assertSee($corpVehicle->plate_number);

        // Quick Access folders: today / upcoming / past
        $this->actingAs($admin)
            ->get('/admin/appointments?folder=today&search='.urlencode($walkinVehicle->plate_number))
            ->assertStatus(200)
            ->assertSee($walkinToday->service_type);

        $this->actingAs($admin)
            ->get('/admin/appointments?folder=upcoming')
            ->assertStatus(200)
            ->assertSee($corpVehicle->plate_number)
            ->assertDontSee($indivVehicle->plate_number);

        $this->actingAs($admin)
            ->get('/admin/appointments?folder=past&search='.urlencode($indivVehicle->plate_number))
            ->assertStatus(200)
            ->assertSee($indivPast->service_type);

        // Type folders: walkin / corporate / individual
        $this->actingAs($admin)
            ->get('/admin/appointments?type=walkin')
            ->assertStatus(200)
            ->assertSee($walkinVehicle->plate_number)
            ->assertDontSee($corpVehicle->plate_number);

        $this->actingAs($admin)
            ->get('/admin/appointments?type=corporate')
            ->assertStatus(200)
            ->assertSee($corpVehicle->plate_number)
            ->assertDontSee($walkinVehicle->plate_number);

        $this->actingAs($admin)
            ->get('/admin/appointments?type=individual')
            ->assertStatus(200)
            ->assertSee($indivVehicle->plate_number)
            ->assertDontSee($walkinVehicle->plate_number);

        // Monthly archive folder + status + sorting modes
        $pastMonth = $pastDate->format('Y-m');
        $this->actingAs($admin)
            ->get('/admin/appointments?month='.$pastMonth.'&search='.urlencode($indivVehicle->plate_number))
            ->assertStatus(200)
            ->assertSee($indivVehicle->plate_number);

        $this->actingAs($admin)
            ->get('/admin/appointments?status=pending')
            ->assertStatus(200)
            ->assertSee($walkinVehicle->plate_number)
            ->assertDontSee($corpVehicle->plate_number);

        foreach (['date_asc', 'date_desc', 'status'] as $sortMode) {
            $this->actingAs($admin)
                ->get('/admin/appointments?sort='.$sortMode)
                ->assertStatus(200);
        }
    }

    public function test_customer_and_corporate_appointments_views_remain_intact(): void
    {
        $individual = User::where('role', 'individual')->firstOrFail();
        $corporate = User::where('role', 'corporate')->whereNotNull('company_id')->firstOrFail();

        $this->actingAs($individual)
            ->get('/customer/appointments')
            ->assertStatus(200)
            ->assertDontSee('Appointments Explorer');

        $this->actingAs($corporate)
            ->get('/client/appointments')
            ->assertStatus(200)
            ->assertDontSee('Appointments Explorer');
    }
}
