<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Company;
use App\Models\JobCard;
use App\Models\LabourCharge;
use App\Models\Notification;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WorkshopQuotationApprovalTest extends TestCase
{
    use DatabaseTransactions;

    public function test_staff_can_send_estimate_and_move_job_card_to_awaiting_approval_with_customer_notification(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create([
            'role' => 'individual',
            'status' => 'active',
            'contact_no' => '012-888 9900',
        ]);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'WQT 1001']);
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
            'diagnosis' => 'Front brake pads worn down to 2mm',
        ]);
        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Brake Pad Replacement',
            'charge' => 140.00,
        ]);

        // View printable estimate page as mechanic
        $this->actingAs($mechanic)
            ->get("/staff/job-cards/{$jobCard->id}/estimate")
            ->assertStatus(200)
            ->assertSee('SEBUT HARGA')
            ->assertSee('WQT 1001')
            ->assertSee('Front brake pads worn down to 2mm')
            ->assertSee('140.00')
            ->assertSee('https://wa.me/60128889900?text=', false);

        // Send estimate for customer approval
        $res = $this->actingAs($mechanic)
            ->post("/staff/job-cards/{$jobCard->id}/estimate/send");

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertSame('awaiting_approval', $jobCard->current_stage);
        $this->assertSame('sent', $jobCard->quote_status);
        $this->assertNotNull($jobCard->quote_sent_at);

        // Customer receives notification pointing to /customer/job-cards/{id}/estimate
        $notification = Notification::where('user_id', $customer->id)
            ->where('url', "/customer/job-cards/{$jobCard->id}/estimate")
            ->latest('id')
            ->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('140.00', $notification->message);
    }

    public function test_customer_can_view_and_approve_estimate_moving_job_card_to_repairing(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active', 'name' => 'Haji Salleh']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'JQT 2002']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
            'quote_sent_at' => now()->subMinutes(10),
        ]);
        LabourCharge::create([
            'job_card_id' => $jobCard->id,
            'description' => 'Timing Belt Service',
            'charge' => 380.00,
        ]);

        // Customer sees approval CTA on appointment detail and estimate page
        $this->actingAs($customer)
            ->get("/customer/appointments/{$appointment->id}")
            ->assertStatus(200)
            ->assertSee('Review & Approve Estimate');

        $this->actingAs($customer)
            ->get("/customer/job-cards/{$jobCard->id}/estimate")
            ->assertStatus(200)
            ->assertSee('Approve Estimate & Proceed with Repair', false)
            ->assertSee('380.00');

        // Customer approves
        $res = $this->actingAs($customer)
            ->post("/customer/job-cards/{$jobCard->id}/estimate/respond", [
                'decision' => 'approved',
                'customer_note' => 'Please use original timing belt.',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertSame('approved', $jobCard->quote_status);
        $this->assertSame('repairing', $jobCard->current_stage);
        $this->assertSame('Haji Salleh (Customer Portal)', $jobCard->quote_approved_by);
        $this->assertSame('Please use original timing belt.', $jobCard->quote_customer_note);
        $this->assertNotNull($jobCard->quote_responded_at);

        // Assigned mechanic notified
        $this->assertTrue(
            Notification::where('user_id', $mechanic->id)
                ->where('url', "/staff/job-cards/{$jobCard->id}")
                ->exists()
        );
    }

    public function test_customer_can_request_revision_moving_job_card_back_to_diagnosing(): void
    {
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $customer = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => $customer->id, 'plate_number' => 'PQT 3003']);
        $appointment = Appointment::factory()->create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
            'quote_sent_at' => now()->subMinutes(5),
        ]);

        $res = $this->actingAs($customer)
            ->post("/customer/job-cards/{$jobCard->id}/estimate/respond", [
                'decision' => 'rejected',
                'customer_note' => 'Skip AC flush for now, only repair radiator hose.',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertSame('rejected', $jobCard->quote_status);
        $this->assertSame('diagnosing', $jobCard->current_stage);
        $this->assertSame('Skip AC flush for now, only repair radiator hose.', $jobCard->quote_customer_note);
    }

    public function test_workshop_can_record_phone_or_whatsapp_approval_on_behalf_of_customer(): void
    {
        $coordinator = User::factory()->create(['role' => 'coordinator', 'status' => 'active', 'name' => 'Aiman Coordinator']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);
        $vehicle = Vehicle::factory()->create(['user_id' => null, 'plate_number' => 'BQT 4004']);
        $appointment = Appointment::factory()->create([
            'user_id' => null,
            'vehicle_id' => $vehicle->id,
            'is_walkin' => true,
            'walkin_name' => 'Encik Musa',
            'walkin_contact' => '013-777 8899',
            'status' => 'confirmed',
        ]);
        $jobCard = JobCard::factory()->create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
        ]);

        $res = $this->actingAs($coordinator)
            ->post("/coordinator/job-cards/{$jobCard->id}/estimate/respond", [
                'decision' => 'approved',
                'customer_note' => 'Customer confirmed via WhatsApp.',
            ]);

        $res->assertRedirect();
        $res->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertSame('approved', $jobCard->quote_status);
        $this->assertSame('repairing', $jobCard->current_stage);
        $this->assertSame('Phone/WhatsApp — recorded by Aiman Coordinator', $jobCard->quote_approved_by);
    }

    public function test_estimate_access_and_approval_enforce_tenant_and_pic_rbac(): void
    {
        $companyA = Company::factory()->create();
        $companyB = Company::factory()->create();

        $primaryPicA = User::factory()->create(['role' => 'corporate', 'company_id' => $companyA->id, 'pic_role' => 'primary', 'status' => 'active']);
        $secondaryPicA = User::factory()->create(['role' => 'corporate', 'company_id' => $companyA->id, 'pic_role' => 'secondary', 'status' => 'active']);
        $primaryPicB = User::factory()->create(['role' => 'corporate', 'company_id' => $companyB->id, 'pic_role' => 'primary', 'status' => 'active']);
        $otherIndividual = User::factory()->create(['role' => 'individual', 'status' => 'active']);
        $mechanic = User::factory()->create(['role' => 'staff', 'status' => 'active']);

        $fleetVehicleA = Vehicle::factory()->create(['user_id' => $primaryPicA->id, 'plate_number' => 'CORP 5005']);
        $appointmentA = Appointment::factory()->create([
            'user_id' => $primaryPicA->id,
            'vehicle_id' => $fleetVehicleA->id,
            'status' => 'confirmed',
        ]);
        $jobCardA = JobCard::factory()->create([
            'appointment_id' => $appointmentA->id,
            'vehicle_id' => $fleetVehicleA->id,
            'staff_id' => $mechanic->id,
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
        ]);

        // Unrelated individual and other company PIC are forbidden
        $this->actingAs($otherIndividual)
            ->get("/customer/job-cards/{$jobCardA->id}/estimate")
            ->assertStatus(403);

        $this->actingAs($otherIndividual)
            ->post("/customer/job-cards/{$jobCardA->id}/estimate/respond", ['decision' => 'approved'])
            ->assertStatus(403);

        $this->actingAs($primaryPicB)
            ->get("/client/job-cards/{$jobCardA->id}/estimate")
            ->assertStatus(403);

        $this->actingAs($primaryPicB)
            ->post("/client/job-cards/{$jobCardA->id}/estimate/respond", ['decision' => 'approved'])
            ->assertStatus(403);

        // Same-company Secondary PIC can view estimate, but cannot approve
        $this->actingAs($secondaryPicA)
            ->get("/client/job-cards/{$jobCardA->id}/estimate")
            ->assertStatus(200)
            ->assertSee('Primary PIC')
            ->assertDontSee('Approve Estimate & Proceed with Repair', false);

        $secPost = $this->actingAs($secondaryPicA)
            ->post("/client/job-cards/{$jobCardA->id}/estimate/respond", ['decision' => 'approved']);
        $secPost->assertRedirect();
        $secPost->assertSessionHas('error');

        $jobCardA->refresh();
        $this->assertSame('sent', $jobCardA->quote_status);
        $this->assertSame('awaiting_approval', $jobCardA->current_stage);

        // Same-company Primary PIC can approve
        $this->actingAs($primaryPicA)
            ->post("/client/job-cards/{$jobCardA->id}/estimate/respond", ['decision' => 'approved'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $jobCardA->refresh();
        $this->assertSame('approved', $jobCardA->quote_status);
        $this->assertSame('repairing', $jobCardA->current_stage);
    }
}
