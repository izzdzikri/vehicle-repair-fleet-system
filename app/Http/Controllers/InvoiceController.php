<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecordPaymentRequest;
use App\Mail\InvoiceMail;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class InvoiceController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        $search = trim((string) $request->input('search'));
        $perPage = 15;

        if (in_array($user->role, ['admin', 'staff', 'coordinator'])) {
            $base = Invoice::query();
        } elseif ($user->role === 'corporate') {
            abort_unless($user->company_id, 403, 'Your corporate account has not been assigned to a company.');
            $companyUserIds = User::where('company_id', $user->company_id)->pluck('id');
            $base = Invoice::whereHas('jobCard.appointment', fn ($q) => $q->whereIn('user_id', $companyUserIds));
        } else {
            $base = Invoice::whereHas('jobCard.appointment', fn ($q) => $q->where('user_id', $user->id));
        }

        if ($search !== '') {
            $base->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%");
            });
        }

        $invoices = $base->with(['jobCard.vehicle', 'jobCard.appointment.user'])
            ->latest()->paginate($perPage)->withQueryString();

        $pendingJobCards = collect();
        if (in_array($user->role, ['admin', 'staff'])) {
            $pendingJobCards = JobCard::with(['vehicle', 'appointment.user'])
                ->where('current_stage', 'completed')
                ->whereDoesntHave('invoice')
                ->latest()
                ->get();
        }

        return view('invoices.index', compact('invoices', 'pendingJobCards', 'search'));
    }

    public function show(Invoice $invoice)
    {
        abort_unless(auth()->user()->can('view', $invoice), 403);

        $invoice->load([
            'jobCard.vehicle', 'jobCard.appointment.user', 'jobCard.staff',
            'jobCard.parts.sparePart', 'jobCard.labourCharges', 'payments.recorder',
            'voider',
        ]);

        return view('invoices.show', compact('invoice'));
    }

    /**
     * Download invoice as a PDF using dompdf.
     * Applies the same scope/ownership guard as show().
     */
    public function downloadPdf(Invoice $invoice)
    {
        abort_unless(auth()->user()->can('view', $invoice), 403);

        $invoice->load([
            'jobCard.vehicle', 'jobCard.appointment.user', 'jobCard.staff',
            'jobCard.parts.sparePart', 'jobCard.labourCharges', 'payments.recorder',
            'jobCard.jobType', 'voider',
        ]);

        $pdf = Pdf::loadView('invoices.pdf', compact('invoice'))
            ->setPaper('a4', 'portrait');

        $filename = 'Invoice-'.$invoice->invoice_number.'.pdf';

        return $pdf->download($filename);
    }

    public function generate(Request $request)
    {
        if (! auth()->user()->hasPermission('invoice.manage')) {
            return back()->with('error', 'You do not have permission to generate invoices. Contact an admin or the assigned accountant.');
        }

        $request->validate([
            'job_card_id' => 'required|exists:job_cards,id',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'discount_amount' => 'nullable|numeric|min:0',
            'discount_reason' => 'nullable|string|max:150',
            'due_date' => 'nullable|date',
            'next_service_km' => 'nullable|integer|min:0|max:2000000',
            'next_service_date' => 'nullable|date',
        ]);

        $jobCard = JobCard::with(['vehicle', 'appointment.user'])->findOrFail($request->job_card_id);

        if ($jobCard->current_stage !== 'completed') {
            return back()->with('error', 'Job must be completed before it can be invoiced.');
        }

        if ($jobCard->invoice) {
            return back()->with('error', 'This job card already has an invoice.');
        }

        $partsCost = $jobCard->parts()->sum(DB::raw('quantity * unit_price'));
        $labourCost = $jobCard->labourCharges()->sum('charge');
        $subtotal = round((float) ($partsCost + $labourCost), 2);

        $discountAmount = round((float) $request->input('discount_amount', 0), 2);
        if ($discountAmount > $subtotal) {
            return back()->with('error', 'Discount cannot exceed the invoice subtotal.');
        }

        $taxableSubtotal = max(0, round($subtotal - $discountAmount, 2));
        $taxRate = (float) $request->input('tax_rate', 0);
        $taxAmount = round($taxableSubtotal * ($taxRate / 100), 2);
        $total = round($taxableSubtotal + $taxAmount, 2);

        $currentMileage = (int) ($jobCard->odometer_in ?? $jobCard->vehicle?->mileage ?? 0);
        $nextServiceKm = $request->filled('next_service_km')
            ? (int) $request->input('next_service_km')
            : ($currentMileage > 0 ? $currentMileage + 10000 : null);
        $nextServiceDate = $request->filled('next_service_date')
            ? $request->input('next_service_date')
            : now()->addMonths(6)->toDateString();

        $customerName = $jobCard->appointment && $jobCard->appointment->is_walkin
            ? ($jobCard->appointment->walkin_name ?? 'Walk-in Customer')
            : ($jobCard->appointment->user->name ?? '—');

        try {
            $invoice = DB::transaction(function () use ($jobCard, $subtotal, $discountAmount, $taxRate, $taxAmount, $total, $nextServiceKm, $nextServiceDate, $customerName, $request) {
                $lockedJobCard = JobCard::where('id', $jobCard->id)->lockForUpdate()->firstOrFail();

                if ($lockedJobCard->invoice()->exists()) {
                    throw new \InvalidArgumentException('This job card already has an invoice.');
                }

                $tempNumber = 'TMP-'.Str::upper(Str::random(12));

                $createdInvoice = Invoice::create([
                    'job_card_id' => $lockedJobCard->id,
                    'invoice_number' => $tempNumber,
                    'customer_name' => $customerName,
                    'subtotal' => $subtotal,
                    'discount_amount' => $discountAmount,
                    'discount_reason' => $discountAmount > 0 ? $request->input('discount_reason') : null,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'due_date' => $request->input('due_date'),
                    'next_service_km' => $nextServiceKm,
                    'next_service_date' => $nextServiceDate,
                    'generated_by' => auth()->id(),
                ]);

                $createdInvoice->update([
                    'invoice_number' => 'INV-'.now()->format('Y').'-'.str_pad($createdInvoice->id, 5, '0', STR_PAD_LEFT),
                ]);

                $createdInvoice->recalculate();

                return $createdInvoice;
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->sendInvoiceEmail($invoice);

        $ownerId = $jobCard->appointment->user_id ?? null;
        if ($ownerId) {
            $owner = User::find($ownerId);
            $prefix = ($owner && $owner->role === 'corporate') ? '/client' : '/customer';
            Notification::send(
                $ownerId,
                'New Invoice',
                "Invoice {$invoice->invoice_number} for RM".number_format($invoice->total, 2).' is ready.',
                "{$prefix}/invoices/{$invoice->id}"
            );
        }

        ActivityLog::record(
            'invoice.generated',
            "Generated invoice {$invoice->invoice_number} for {$invoice->customer_name} (RM".number_format($invoice->total, 2).')',
            $invoice
        );

        $prefix = auth()->user()->role === 'admin' ? 'admin' : 'staff';

        return redirect("/{$prefix}/invoices/{$invoice->id}")->with('success', 'Invoice generated and emailed to the customer.');
    }

    public function addPayment(RecordPaymentRequest $request, Invoice $invoice)
    {
        if (! auth()->user()->hasPermission('invoice.manage')) {
            return back()->with('error', 'You do not have permission to record payments. Contact an admin or the assigned accountant.');
        }

        $request->validate([
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,duitnow_qr,bank_transfer,card,ewallet,online',
            'reference_no' => 'nullable|string|max:100',
            'paid_at' => 'nullable|date',
        ]);

        try {
            DB::transaction(function () use ($invoice, $request) {
                $lockedInvoice = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

                if ($lockedInvoice->status === 'void') {
                    throw new \InvalidArgumentException('Cannot record a payment on a voided invoice.');
                }

                if ($request->amount > $lockedInvoice->balance) {
                    throw new \InvalidArgumentException('Payment exceeds the outstanding balance.');
                }

                Payment::create([
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $request->amount,
                    'method' => $request->method,
                    'reference_no' => $request->reference_no,
                    'paid_at' => $request->paid_at ?? now(),
                    'recorded_by' => auth()->id(),
                ]);

                $lockedInvoice->recalculate();
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        $invoice->refresh();
        $this->sendInvoiceEmail($invoice);

        ActivityLog::record(
            'invoice.payment',
            'Recorded RM'.number_format($request->amount, 2)." payment for invoice {$invoice->invoice_number}",
            $invoice
        );

        return back()->with('success', 'Payment recorded.');
    }

    /**
     * Void an unpaid invoice so a corrected replacement invoice can be issued.
     */
    public function void(Request $request, Invoice $invoice)
    {
        if (! auth()->user()->hasPermission('invoice.manage')) {
            return back()->with('error', 'You do not have permission to void invoices.');
        }

        $request->validate([
            'void_reason' => 'required|string|max:255',
        ]);

        try {
            DB::transaction(function () use ($invoice, $request) {
                $locked = Invoice::where('id', $invoice->id)->lockForUpdate()->firstOrFail();

                if ($locked->status === 'void') {
                    throw new \InvalidArgumentException('This invoice has already been voided.');
                }

                if ((float) $locked->amount_paid > 0 || $locked->payments()->exists()) {
                    throw new \InvalidArgumentException('Cannot void an invoice with recorded payments. Only unpaid invoices can be voided.');
                }

                $locked->update([
                    'status' => 'void',
                    'void_reason' => trim($request->input('void_reason')),
                    'voided_at' => now(),
                    'voided_by' => auth()->id(),
                ]);
            });
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        ActivityLog::record(
            'invoice.voided',
            "Voided invoice {$invoice->invoice_number}: {$request->input('void_reason')}",
            $invoice
        );

        return back()->with('success', "Invoice {$invoice->invoice_number} has been voided. You can now issue a replacement invoice for Job Card #{$invoice->job_card_id}.");
    }

    /**
     * Manually re-send an invoice email (e.g. customer says they never got it).
     */
    public function resend(Invoice $invoice)
    {
        abort_unless(auth()->user()->hasPermission('invoice.manage'), 403, 'You do not have permission to resend invoices.');

        $invoice->load('jobCard.appointment.user');
        $email = $invoice->jobCard->appointment->user->email ?? null;

        if (! $email) {
            return back()->with('error', 'This customer has no email on file (walk-in customer or missing email address).');
        }

        try {
            Mail::to($email)->send(new InvoiceMail($invoice));

            return back()->with('success', "Invoice emailed to {$email}.");
        } catch (\Throwable $e) {
            Log::error('Invoice email resend failed: '.$e->getMessage(), ['invoice_id' => $invoice->id]);

            return back()->with('error', 'Unable to send invoice email at this time. Please check the mail server configuration.');
        }
    }

    private function sendInvoiceEmail(Invoice $invoice): void
    {
        $invoice->load('jobCard.appointment.user');
        $email = $invoice->jobCard->appointment->user->email ?? null;
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new InvoiceMail($invoice));
        } catch (\Throwable $e) {
            Log::warning('Invoice email failed: '.$e->getMessage());
        }
    }
}
