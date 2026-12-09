<?php

namespace Tests\Feature;

use App\Mail\EstimateMail;
use App\Models\Appointment;
use App\Models\JobCard;
use App\Models\JobType;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class PublicEstimateApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private function makeOpenRegisteredJobCard(User $admin): JobCard
    {
        $customer = User::whereIn('role', ['individual', 'corporate'])
            ->whereNotNull('email')
            ->firstOrFail();

        $vehicle = Vehicle::where('user_id', $customer->id)->first() ?? Vehicle::firstOrFail();
        $staff = User::where('role', 'staff')->first() ?? $admin;
        $jobType = JobType::first();

        $appointment = Appointment::create([
            'user_id' => $customer->id,
            'vehicle_id' => $vehicle->id,
            'date' => now()->toDateString(),
            'time' => '10:00',
            'service_type' => $jobType?->name ?? 'General Inspection',
            'status' => 'confirmed',
            'is_walkin' => false,
        ]);

        return JobCard::create([
            'appointment_id' => $appointment->id,
            'vehicle_id' => $vehicle->id,
            'staff_id' => $staff->id,
            'job_type_id' => $jobType?->id,
            'current_stage' => 'diagnosing',
            'diagnosis' => 'Front brake pads worn down',
            'total_cost' => 180.00,
        ]);
    }

    public function test_unsigned_or_tampered_public_estimate_url_is_rejected_with_403(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $jobCard = $this->makeOpenRegisteredJobCard($admin);

        $this->get("/estimates/{$jobCard->id}/review")->assertStatus(403);

        $validUrl = URL::temporarySignedRoute('estimates.public.show', now()->addDays(14), ['jobCard' => $jobCard->id]);
        $tamperedUrl = preg_replace('/signature=[a-f0-9]+/i', 'signature=000000000000', $validUrl);

        $this->get($tamperedUrl)->assertStatus(403);
    }

    public function test_send_estimate_dispatches_estimate_mail_with_signed_approval_link(): void
    {
        Mail::fake();

        $admin = User::where('role', 'admin')->firstOrFail();
        $jobCard = $this->makeOpenRegisteredJobCard($admin);

        $this->actingAs($admin)
            ->post("/admin/job-cards/{$jobCard->id}/estimate/send")
            ->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertEquals('sent', $jobCard->quote_status);
        $this->assertEquals('awaiting_approval', $jobCard->current_stage);

        Mail::assertQueued(EstimateMail::class, function (EstimateMail $mail) use ($jobCard) {
            return $mail->jobCard->id === $jobCard->id
                && str_contains($mail->approvalUrl, "/estimates/{$jobCard->id}/review")
                && str_contains($mail->approvalUrl, 'signature=');
        });
    }

    public function test_guest_can_approve_estimate_via_signed_link_and_cannot_double_approve(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $jobCard = $this->makeOpenRegisteredJobCard($admin);
        $jobCard->update([
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
            'quote_sent_at' => now(),
        ]);

        $showUrl = URL::temporarySignedRoute('estimates.public.show', now()->addDays(14), ['jobCard' => $jobCard->id]);
        $respondUrl = URL::temporarySignedRoute('estimates.public.respond', now()->addDays(14), ['jobCard' => $jobCard->id]);

        // Guest review page renders cleanly
        $this->get($showUrl)
            ->assertStatus(200)
            ->assertSee('SEBUT HARGA')
            ->assertSee('Approve Estimate');

        // Guest approves online
        $this->post($respondUrl, [
            'decision' => 'approved',
            'signer_name' => 'Encik Ahmad',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertEquals('approved', $jobCard->quote_status);
        $this->assertEquals('repairing', $jobCard->current_stage);
        $this->assertEquals('Encik Ahmad (Online Approval Link)', $jobCard->quote_approved_by);

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'job_card.quote_approved',
            'subject_id' => $jobCard->id,
        ]);

        // Second approval attempt is blocked cleanly
        $this->post($respondUrl, [
            'decision' => 'approved',
            'signer_name' => 'Encik Ahmad',
        ])->assertRedirect($showUrl)->assertSessionHas('error');
    }

    public function test_guest_can_request_revision_via_signed_link_returning_job_to_diagnosing(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $jobCard = $this->makeOpenRegisteredJobCard($admin);
        $jobCard->update([
            'current_stage' => 'awaiting_approval',
            'quote_status' => 'sent',
            'quote_sent_at' => now(),
        ]);

        $showUrl = URL::temporarySignedRoute('estimates.public.show', now()->addDays(14), ['jobCard' => $jobCard->id]);
        $respondUrl = URL::temporarySignedRoute('estimates.public.respond', now()->addDays(14), ['jobCard' => $jobCard->id]);

        $this->post($respondUrl, [
            'decision' => 'rejected',
            'signer_name' => 'Puan Siti',
            'customer_note' => 'Use standard pads instead',
        ])->assertRedirect($showUrl)->assertSessionHas('success');

        $jobCard->refresh();
        $this->assertEquals('rejected', $jobCard->quote_status);
        $this->assertEquals('diagnosing', $jobCard->current_stage);
        $this->assertEquals('Use standard pads instead', $jobCard->quote_customer_note);
    }
}
