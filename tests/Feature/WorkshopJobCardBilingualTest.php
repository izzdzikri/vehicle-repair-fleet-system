<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopJobCardBilingualTest extends TestCase
{
    use DatabaseTransactions;

    public function test_job_card_renders_bm_en_toggle_and_malay_translations_with_canonical_english_values(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'BML 7001']);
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

        $res = $this->actingAs($mechanic)->get("/staff/job-cards/{$jobCard->id}");

        $res->assertStatus(200);
        $res->assertSee('jobCardLangToggle()', false);
        $res->assertSee("setLang('en')", false);
        $res->assertSee("setLang('ms')", false);

        // Malay translations present for Alpine runtime toggle
        $res->assertSee('Enjin panas melampau (Overheat)');
        $res->assertSee('Kebocoran minyak enjin');
        $res->assertSee('Menunggu Kelulusan');
        $res->assertSee('Alat Ganti Digunakan');
        $res->assertSee('Caj Upah / Buruh', false);

        // Canonical English checkbox values preserved for consistent DB reporting
        $res->assertSee('value="Overheating"', false);
        $res->assertSee('value="Oil leak"', false);
    }

    public function test_saving_symptoms_persists_canonical_english_values_for_consistent_reporting(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'BML 7002']);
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

        $this->actingAs($mechanic)->post("/staff/job-cards/{$jobCard->id}/symptoms", [
            'diagnosis' => 'Radiator cap seal worn',
            'symptoms' => ['Overheating', 'Oil leak'],
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(['Overheating', 'Oil leak'], $jobCard->fresh()->symptoms);
    }
}
