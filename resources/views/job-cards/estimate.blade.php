@extends('layouts.app')
@section('page-title', 'Estimate / Sebut Harga — Job Card #' . $jobCard->id)

@push('head')
<style>
@media print {
    @page {
        size: A4 portrait;
        margin: 10mm 12mm;
    }
    .estimate-sheet {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .signature-block, table, tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }
}
</style>
@endpush

@section('content')
@php
    $user = auth()->user();
    $rolePrefix = match($user->role) {
        'admin'       => 'admin',
        'staff'       => 'staff',
        'coordinator' => 'coordinator',
        'corporate'   => 'client',
        default       => 'customer',
    };
    $isWorkshop = in_array($user->role, ['admin', 'staff', 'coordinator'], true);
    $canEdit    = $isWorkshop && $jobCard->canBeEditedBy($user);

    $backHref = $isWorkshop
        ? "/{$rolePrefix}/job-cards/{$jobCard->id}"
        : ($jobCard->appointment ? "/{$rolePrefix}/appointments/{$jobCard->appointment->id}" : "/{$rolePrefix}/dashboard");

    $estNumber  = 'EST-' . ($jobCard->created_at?->format('Y') ?? now()->format('Y')) . '-' . str_pad((string) $jobCard->id, 5, '0', STR_PAD_LEFT);
    $partsCost  = $jobCard->parts_cost;
    $labourCost = $jobCard->labour_cost;
    $estTotal   = $partsCost + $labourCost;

    $rawPhone = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_contact ?? null)
        : ($jobCard->appointment?->user?->contact_no ?? $jobCard->vehicle?->owner?->contact_no);
    $digits = $rawPhone ? preg_replace('/\D+/', '', $rawPhone) : '';
    if ($digits !== '') {
        if (str_starts_with($digits, '0')) {
            $digits = '60' . substr($digits, 1);
        } elseif (!str_starts_with($digits, '60')) {
            $digits = '60' . $digits;
        }
    }
    $waPhone = strlen($digits) >= 10 ? $digits : null;
    $plate   = $jobCard->vehicle?->plate_number ?? 'your vehicle';
    $diagSummary = $jobCard->diagnosis ?: ($jobCard->jobType?->name ?? $jobCard->appointment?->service_type ?? 'General Inspection');
    $publicApprovalUrl = \Illuminate\Support\Facades\URL::temporarySignedRoute('estimates.public.show', now()->addDays(14), ['jobCard' => $jobCard->id]);
    $waText = "Sebut Harga / Repair Estimate ({$estNumber})\n"
        . "Job Card #{$jobCard->id} • Plate: {$plate}\n"
        . "Diagnosis: {$diagSummary}\n"
        . "Parts: RM " . number_format($partsCost, 2) . "\n"
        . "Labour: RM " . number_format($labourCost, 2) . "\n"
        . "Estimated Total: RM " . number_format($estTotal, 2) . "\n\n"
        . "Review & Approve Online (14-day link):\n{$publicApprovalUrl}\n\n"
        . "Sila tekan pautan di atas atau balas 'SETUJU / APPROVE' jika bersetuju untuk kami meneruskan pembaikan. Terima kasih.";
    $waUrl = $waPhone ? "https://wa.me/{$waPhone}?text=" . rawurlencode($waText) : null;

    $quoteStatus = $jobCard->quote_status ?? 'draft';
    $statusMeta = match($quoteStatus) {
        'approved' => ['label' => 'Approved / Diluluskan', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'rejected' => ['label' => 'Revision Requested / Semak Semula', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
        'sent'     => ['label' => 'Sent — Awaiting Approval', 'class' => 'bg-orange-50 text-orange-700 border-orange-200'],
        default    => ['label' => 'Draft Estimate', 'class' => 'bg-gray-100 text-gray-700 border-gray-200'],
    };

    $customerName = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_name ?? 'Walk-in Customer')
        : ($jobCard->appointment?->user?->name ?? $jobCard->vehicle?->owner?->name ?? '—');
    $customerContact = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_contact ?? '—')
        : ($jobCard->appointment?->user?->contact_no ?? $jobCard->vehicle?->owner?->contact_no ?? '—');
@endphp

<div class="max-w-3xl mx-auto space-y-6">

    {{-- Top Action Bar --}}
    <div class="flex justify-between items-center flex-wrap gap-3 no-print">
        <a href="{{ $backHref }}"
            class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm transition">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i>
            {{ $isWorkshop ? 'Back to Job Card' : 'Back' }}
        </a>

        <div class="flex items-center gap-2 flex-wrap">
            @if($isWorkshop && $jobCard->current_stage !== 'completed')
            <div x-data="{ copied: false }" class="inline-flex">
                <button type="button"
                    @click="navigator.clipboard?.writeText(@js($publicApprovalUrl)); copied = true; setTimeout(() => copied = false, 2500)"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold bg-blue-50 border border-blue-200 text-blue-700 px-3.5 py-2 rounded-xl hover:bg-blue-100 transition shadow-sm">
                    <i data-lucide="link" class="w-3.5 h-3.5" aria-hidden="true"></i>
                    <span x-text="copied ? 'Copied Link!' : 'Copy Approval Link'"></span>
                </button>
            </div>
            @endif
            @if($isWorkshop && $waUrl)
            <a href="{{ $waUrl }}" target="_blank" rel="noopener"
                class="inline-flex items-center gap-1.5 text-xs font-semibold bg-emerald-600 text-white px-3.5 py-2 rounded-xl hover:bg-emerald-700 transition shadow-sm">
                <i data-lucide="message-circle" class="w-3.5 h-3.5" aria-hidden="true"></i> WhatsApp Sebut Harga
            </a>
            @endif
            <button type="button" onclick="window.print()"
                class="inline-flex items-center gap-1.5 text-xs font-semibold bg-white border border-gray-200 text-gray-700 px-3.5 py-2 rounded-xl hover:bg-gray-50 transition shadow-sm">
                <i data-lucide="printer" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i> Print Sebut Harga
            </button>
        </div>
    </div>

    {{-- Interactive Approval / Workshop Dispatch Panel --}}
    @if($jobCard->current_stage !== 'completed')
        @if(!$isWorkshop)
            @if($user->role === 'corporate' && $user->isSecondaryPic())
            <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl text-xs font-medium text-blue-800 flex items-center gap-2.5 no-print">
                <i data-lucide="info" class="w-4 h-4 shrink-0 text-blue-600" aria-hidden="true"></i>
                <span>View-only access: only your company's <strong>Primary PIC</strong> can approve or request revisions on repair estimates.</span>
            </div>
            @elseif(in_array($jobCard->quote_status, ['sent', null], true) || $jobCard->current_stage === 'awaiting_approval')
            <div class="bg-white rounded-xl border-2 border-orange-200 shadow-sm p-6 no-print" x-data="{ showReject: false }">
                <div class="flex items-start justify-between gap-4 flex-wrap mb-4">
                    <div>
                        <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-orange-50 text-orange-700 border border-orange-200 mb-2">
                            <i data-lucide="clipboard-check" class="w-3.5 h-3.5" aria-hidden="true"></i> Approval Required
                        </span>
                        <h3 class="text-base font-bold text-gray-900">Approve Repair Estimate (RM {{ number_format($estTotal, 2) }})</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Please confirm if we may proceed with the listed parts and labour for {{ $plate }}.</p>
                    </div>
                </div>

                <div class="flex items-center gap-3 flex-wrap">
                    <form method="POST" action="/{{ $rolePrefix }}/job-cards/{{ $jobCard->id }}/estimate/respond">
                        @csrf
                        <input type="hidden" name="decision" value="approved">
                        <button type="submit"
                            class="inline-flex items-center gap-2 bg-emerald-600 text-white px-5 py-2.5 rounded-xl text-xs font-bold hover:bg-emerald-700 transition shadow-sm">
                            <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i>
                            Approve Estimate & Proceed with Repair
                        </button>
                    </form>

                    <button type="button" @click="showReject = !showReject"
                        class="inline-flex items-center gap-1.5 bg-white border border-rose-200 text-rose-700 px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-rose-50 transition">
                        <i data-lucide="message-square-warning" class="w-4 h-4" aria-hidden="true"></i>
                        Request Revision
                    </button>
                </div>

                <form x-show="showReject" x-transition method="POST" action="/{{ $rolePrefix }}/job-cards/{{ $jobCard->id }}/estimate/respond"
                    class="mt-4 pt-4 border-t border-gray-100 space-y-3" style="display:none">
                    @csrf
                    <input type="hidden" name="decision" value="rejected">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Revision Note / Reason (optional)</label>
                        <textarea name="customer_note" rows="2" maxlength="500"
                            placeholder="e.g. Please use aftermarket pads instead of OEM, or hold tyre alignment."
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-500 bg-white"></textarea>
                    </div>
                    <button type="submit"
                        class="bg-rose-600 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-rose-700 transition shadow-sm">
                        Submit Revision Request
                    </button>
                </form>
            </div>
            @endif
        @elseif($canEdit)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 no-print" x-data="{ showReject: false }">
                <div class="flex items-center justify-between flex-wrap gap-3">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-gray-400">Workshop Quotation Controls</p>
                        <p class="text-xs text-gray-600 mt-0.5">Send this estimate to the customer portal or record verbal/WhatsApp approval.</p>
                    </div>
                    <div class="flex items-center gap-2 flex-wrap">
                        @if($jobCard->quote_status !== 'approved')
                        <form method="POST" action="/{{ $rolePrefix }}/job-cards/{{ $jobCard->id }}/estimate/send">
                            @csrf
                            <button type="submit"
                                class="inline-flex items-center gap-1.5 bg-slate-900 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-slate-800 transition shadow-sm">
                                <i data-lucide="send" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                {{ $jobCard->quote_status === 'sent' ? 'Resend Estimate for Approval' : 'Send Estimate for Approval' }}
                            </button>
                        </form>
                        @endif

                        @if($jobCard->quote_status === 'sent' || $jobCard->current_stage === 'awaiting_approval')
                        <form method="POST" action="/{{ $rolePrefix }}/job-cards/{{ $jobCard->id }}/estimate/respond">
                            @csrf
                            <input type="hidden" name="decision" value="approved">
                            <button type="submit"
                                class="inline-flex items-center gap-1.5 bg-emerald-600 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-emerald-700 transition shadow-sm">
                                <i data-lucide="phone-call" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                Record Customer Approval (Phone / WhatsApp)
                            </button>
                        </form>
                        <button type="button" @click="showReject = !showReject"
                            class="inline-flex items-center gap-1.5 bg-white border border-rose-200 text-rose-700 px-3.5 py-2 rounded-xl text-xs font-semibold hover:bg-rose-50 transition">
                            Mark Revision Requested
                        </button>
                        @endif
                    </div>
                </div>

                @if($jobCard->quote_status === 'sent' || $jobCard->current_stage === 'awaiting_approval')
                <form x-show="showReject" x-transition method="POST" action="/{{ $rolePrefix }}/job-cards/{{ $jobCard->id }}/estimate/respond"
                    class="mt-4 pt-4 border-t border-gray-100 space-y-3" style="display:none">
                    @csrf
                    <input type="hidden" name="decision" value="rejected">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Customer Feedback / Revision Note</label>
                        <textarea name="customer_note" rows="2" maxlength="500"
                            placeholder="Note what the customer asked to adjust..."
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-500 bg-white"></textarea>
                    </div>
                    <button type="submit"
                        class="bg-rose-600 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-rose-700 transition shadow-sm">
                        Confirm Revision Requested
                    </button>
                </form>
                @endif
            </div>
        @endif
    @endif

    {{-- Official Printable Estimate / Sebut Harga Sheet --}}
    <div class="estimate-sheet bg-white rounded-xl border border-gray-200/80 shadow-sm p-6 md:p-10">

        {{-- Letterhead --}}
        <div class="flex justify-between items-start border-b-2 border-blue-600 pb-6 mb-6 flex-wrap gap-4">
            <div class="flex items-start gap-3">
                @if(file_exists(public_path('images/invoice-logo.png')))
                <img src="{{ asset('images/invoice-logo.png') }}" alt="Teraju Setia Enterprise" class="w-14 h-14 object-contain">
                @endif
                <div>
                    <h1 class="text-xl font-extrabold text-blue-700 tracking-tight">Teraju Setia Enterprise</h1>
                    <p class="text-xs text-gray-500 leading-relaxed mt-0.5">
                        No. 1, Jalan Malinja 2, Taman Perindustrian Matahari<br>
                        86000 Kluang, Johor Darul Ta'zim, Malaysia<br>
                        Tel: 07-787 8728 &bull; admin@terajusetia.my
                    </p>
                </div>
            </div>
            <div class="text-right">
                <p class="text-2xl font-black text-gray-900 tracking-tight">SEBUT HARGA</p>
                <p class="text-xs font-bold uppercase tracking-widest text-gray-400">Repair Estimate</p>
                <p class="text-sm font-mono font-bold text-blue-600 mt-1">{{ $estNumber }}</p>
                <p class="text-xs text-gray-500 mt-1">
                    Date: {{ ($jobCard->quote_sent_at ?? $jobCard->updated_at ?? now())->format('d M Y') }}<br>
                    Valid Until: {{ ($jobCard->quote_sent_at ?? now())->copy()->addDays(14)->format('d M Y') }}
                </p>
                <span class="inline-block mt-2 text-[11px] font-bold px-2.5 py-0.5 rounded-full border {{ $statusMeta['class'] }}">
                    {{ $statusMeta['label'] }}
                </span>
            </div>
        </div>

        {{-- Approval Audit Banner --}}
        @if($jobCard->quote_status === 'approved')
        <div class="mb-6 p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-xs text-emerald-900">
            <p class="font-bold">Approved by: {{ $jobCard->quote_approved_by ?? 'Customer' }}</p>
            @if($jobCard->quote_responded_at)
            <p class="text-emerald-700 mt-0.5">Responded on {{ $jobCard->quote_responded_at->format('d M Y, H:i') }}</p>
            @endif
            @if($jobCard->quote_customer_note)
            <p class="mt-1 italic">"{{ $jobCard->quote_customer_note }}"</p>
            @endif
        </div>
        @elseif($jobCard->quote_status === 'rejected')
        <div class="mb-6 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-900">
            <p class="font-bold">Revision Requested by: {{ $jobCard->quote_approved_by ?? 'Customer' }}</p>
            @if($jobCard->quote_responded_at)
            <p class="text-rose-700 mt-0.5">Responded on {{ $jobCard->quote_responded_at->format('d M Y, H:i') }}</p>
            @endif
            @if($jobCard->quote_customer_note)
            <p class="mt-1 italic">Note: "{{ $jobCard->quote_customer_note }}"</p>
            @endif
        </div>
        @endif

        {{-- Customer & Vehicle Details --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="p-4 bg-gray-50 rounded-xl border border-gray-100">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-1">Prepared For</p>
                <p class="text-sm font-bold text-gray-900">{{ $customerName }}</p>
                @if($jobCard->vehicle?->isFleet())
                <p class="text-xs text-gray-600 mt-0.5">
                    Fleet: {{ $jobCard->vehicle?->company?->name ?? ($jobCard->vehicle?->owner?->company?->name ?? 'Corporate') }}
                </p>
                @endif
                <p class="text-xs text-gray-500 mt-0.5">Contact: {{ $customerContact }}</p>
            </div>
            <div class="p-4 bg-gray-50 rounded-xl border border-gray-100">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-1">Vehicle & Job Reference</p>
                <p class="text-sm font-bold text-gray-900 font-mono">{{ $jobCard->vehicle?->plate_number ?? '—' }}</p>
                <p class="text-xs text-gray-600 mt-0.5">
                    {{ $jobCard->vehicle?->brand ?? '' }} {{ $jobCard->vehicle?->model ?? '' }}
                    @if($jobCard->vehicle?->year) ({{ $jobCard->vehicle->year }}) @endif
                </p>
                <p class="text-xs text-gray-500 mt-0.5">
                    Job Card #{{ $jobCard->id }} &bull; Technician: {{ $jobCard->staff?->name ?? 'Unassigned' }}
                </p>
            </div>
        </div>

        {{-- Diagnosis & Observed Symptoms --}}
        <div class="mb-6 p-4 bg-amber-50/50 border border-amber-200/70 rounded-xl">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800 mb-1">Diagnosis & Inspection Findings</p>
            <p class="text-sm font-semibold text-gray-900">{{ $jobCard->diagnosis ?: ($jobCard->jobType?->name ?? $jobCard->appointment?->service_type ?? 'Pending technical notes') }}</p>
            @if(!empty($jobCard->symptoms))
            <div class="flex flex-wrap gap-1.5 mt-2">
                @foreach($jobCard->symptoms as $symptom)
                <span class="text-[11px] bg-white border border-amber-200 text-amber-900 px-2 py-0.5 rounded-full">{{ $symptom }}</span>
                @endforeach
            </div>
            @endif
            @if($jobCard->technician_notes)
            <p class="text-xs text-gray-600 mt-2 italic">Notes: {{ $jobCard->technician_notes }}</p>
            @endif
        </div>

        {{-- Itemized Parts & Labour --}}
        <div class="mb-6">
            <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Estimated Breakdown (Parts & Labour)</h3>
            <div class="overflow-x-auto border border-gray-200 rounded-xl">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-900 text-white text-[11px] uppercase tracking-wider">
                            <th class="px-4 py-2.5">Description</th>
                            <th class="px-4 py-2.5 text-center">Type</th>
                            <th class="px-4 py-2.5 text-right">Qty</th>
                            <th class="px-4 py-2.5 text-right">Unit (RM)</th>
                            <th class="px-4 py-2.5 text-right">Subtotal (RM)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 text-xs">
                        @foreach($jobCard->parts as $part)
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">
                                {{ $part->sparePart?->name ?? 'Spare Part' }}
                                @if($part->sparePart?->brand)
                                <span class="text-gray-400">({{ $part->sparePart->brand }})</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center text-gray-500">Part</td>
                            <td class="px-4 py-2.5 text-right">{{ $part->quantity }}</td>
                            <td class="px-4 py-2.5 text-right">{{ number_format($part->unit_price, 2) }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold">{{ number_format($part->quantity * $part->unit_price, 2) }}</td>
                        </tr>
                        @endforeach

                        @foreach($jobCard->labourCharges as $labour)
                        <tr>
                            <td class="px-4 py-2.5 font-medium text-gray-900">
                                {{ $labour->description }}
                                @if($labour->remark)
                                <p class="text-[11px] text-gray-400 italic">{{ $labour->remark }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-center text-gray-500">Labour</td>
                            <td class="px-4 py-2.5 text-right">1</td>
                            <td class="px-4 py-2.5 text-right">{{ number_format($labour->charge, 2) }}</td>
                            <td class="px-4 py-2.5 text-right font-semibold">{{ number_format($labour->charge, 2) }}</td>
                        </tr>
                        @endforeach

                        @if($jobCard->parts->isEmpty() && $jobCard->labourCharges->isEmpty())
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-gray-400">
                                No parts or labour charges added to this estimate yet.
                            </td>
                        </tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Totals --}}
        <div class="flex justify-end mb-8">
            <div class="w-full max-w-xs space-y-1.5 text-xs">
                <div class="flex justify-between text-gray-600">
                    <span>Parts Subtotal</span>
                    <span>RM {{ number_format($partsCost, 2) }}</span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Labour & Service Subtotal</span>
                    <span>RM {{ number_format($labourCost, 2) }}</span>
                </div>
                <div class="flex justify-between text-base font-extrabold text-blue-700 pt-2 border-t border-gray-200">
                    <span>Estimated Total</span>
                    <span>RM {{ number_format($estTotal, 2) }}</span>
                </div>
            </div>
        </div>

        {{-- Terms & Counter Signature --}}
        <div class="signature-block border-t border-gray-200 pt-5 text-[11px] text-gray-500 space-y-4">
            <p class="leading-relaxed">
                <strong>Terms / Terma:</strong> This quotation excludes SST (if applicable) and covers the inspected scope listed above.
                Any additional hidden defects discovered after disassembly will require further customer approval before work proceeds.
            </p>
            <div class="grid grid-cols-2 gap-8 pt-6 text-gray-700">
                <div>
                    <div class="border-b border-gray-400 h-8 mb-1"></div>
                    <p class="font-semibold">Workshop Representative / Service Advisor</p>
                </div>
                <div>
                    <div class="border-b border-gray-400 h-8 mb-1"></div>
                    <p class="font-semibold">Customer Approval Signature & Date</p>
                </div>
            </div>
        </div>
    </div>

</div>
@endsection
