<?php

namespace App\Mail;

use App\Models\JobCard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class EstimateMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public JobCard $jobCard, public string $approvalUrl) {}

    public function build()
    {
        $this->jobCard->loadMissing([
            'vehicle.owner',
            'appointment.user',
            'parts.sparePart',
            'labourCharges',
            'jobType',
        ]);

        $estNumber = 'EST-'
            .($this->jobCard->created_at?->format('Y') ?? now()->format('Y'))
            .'-'
            .str_pad((string) $this->jobCard->id, 5, '0', STR_PAD_LEFT);

        return $this->subject("Repair Estimate {$estNumber} — Teraju Setia Enterprise")
            ->view('emails.estimate', [
                'estNumber' => $estNumber,
            ]);
    }
}
