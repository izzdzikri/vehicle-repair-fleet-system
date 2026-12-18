<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\JobCard;
use App\Models\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class PublicEstimateController extends Controller
{
    public function show(JobCard $jobCard)
    {
        $jobCard->load([
            'vehicle.owner',
            'staff',
            'parts.sparePart',
            'appointment.user',
            'jobType',
            'labourCharges',
        ]);

        $respondUrl = URL::temporarySignedRoute(
            'estimates.public.respond',
            now()->addDays(14),
            ['jobCard' => $jobCard->id]
        );

        return view('job-cards.public-estimate', compact('jobCard', 'respondUrl'));
    }

    public function respond(Request $request, JobCard $jobCard)
    {
        $validated = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'signer_name' => 'required|string|max:100',
            'customer_note' => 'nullable|string|max:500',
        ]);

        $reviewUrl = URL::temporarySignedRoute(
            'estimates.public.show',
            now()->addDays(14),
            ['jobCard' => $jobCard->id]
        );

        $signer = trim($validated['signer_name']);
        $actorLabel = "{$signer} (Online Approval Link)";
        $decision = $validated['decision'];

        try {
            $locked = DB::transaction(function () use ($jobCard, $decision, $actorLabel, $validated) {
                $locked = JobCard::where('id', $jobCard->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->current_stage === 'completed') {
                    throw new \InvalidArgumentException('This job card is already completed.');
                }

                if ($locked->quote_status === 'approved') {
                    throw new \InvalidArgumentException('This estimate has already been approved.');
                }

                if ($decision === 'approved') {
                    $update = [
                        'quote_status' => 'approved',
                        'quote_responded_at' => now(),
                        'quote_approved_by' => $actorLabel,
                        'quote_customer_note' => $validated['customer_note'] ?? null,
                    ];
                    if ($locked->current_stage === 'awaiting_approval') {
                        $update['current_stage'] = 'repairing';
                    }
                    $locked->update($update);

                    ActivityLog::record(
                        'job_card.quote_approved',
                        "Estimate approved online for Job Card #{$locked->id} by {$actorLabel}.",
                        $locked
                    );
                } else {
                    $update = [
                        'quote_status' => 'rejected',
                        'quote_responded_at' => now(),
                        'quote_approved_by' => $actorLabel,
                        'quote_customer_note' => $validated['customer_note'] ?? null,
                    ];
                    if ($locked->current_stage === 'awaiting_approval') {
                        $update['current_stage'] = 'diagnosing';
                    }
                    $locked->update($update);

                    ActivityLog::record(
                        'job_card.quote_rejected',
                        "Revision requested online for Job Card #{$locked->id} by {$actorLabel}.",
                        $locked
                    );
                }

                return $locked;
            });
        } catch (\InvalidArgumentException $e) {
            return redirect($reviewUrl)->with('error', $e->getMessage());
        }

        $jobCard->loadMissing('vehicle');
        $plate = $jobCard->vehicle?->plate_number ?? 'Vehicle';

        if ($jobCard->staff_id) {
            if ($decision === 'approved') {
                Notification::send(
                    $jobCard->staff_id,
                    "Estimate Approved Online — Job Card #{$jobCard->id}",
                    "{$plate} estimate was approved online by {$signer}. Ready to proceed with repair.",
                    "/staff/job-cards/{$jobCard->id}"
                );
            } else {
                $noteSuffix = ! empty($validated['customer_note']) ? " Note: {$validated['customer_note']}" : '';
                Notification::send(
                    $jobCard->staff_id,
                    "Estimate Revision Requested Online — Job Card #{$jobCard->id}",
                    "{$plate} customer ({$signer}) requested estimate changes.{$noteSuffix}",
                    "/staff/job-cards/{$jobCard->id}"
                );
            }
        }

        $flashMessage = $decision === 'approved'
            ? 'Thank you! Your approval has been recorded and our workshop has been notified.'
            : 'Your revision request has been sent to our workshop team.';

        return redirect($reviewUrl)->with('success', $flashMessage);
    }
}
