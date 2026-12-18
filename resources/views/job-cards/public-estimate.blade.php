@extends('layouts.guest')

@section('title', 'Repair Estimate / Sebut Harga — Job Card #' . $jobCard->id)
@section('body-class', 'min-h-screen bg-slate-100 py-8 px-4')
@section('body-style', '')

@section('content')
@php
    $estNumber = 'EST-' . ($jobCard->created_at?->format('Y') ?? now()->format('Y')) . '-' . str_pad((string) $jobCard->id, 5, '0', STR_PAD_LEFT);
    $partsCost = (float) $jobCard->parts->sum(fn ($p) => $p->quantity * $p->unit_price);
    $labourCost = (float) $jobCard->labourCharges->sum('charge');
    $estTotal = $partsCost + $labourCost;

    $quoteStatus = $jobCard->quote_status ?? 'draft';
    $statusMeta = match ($quoteStatus) {
        'approved' => ['label' => 'Approved / Diluluskan', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
        'rejected' => ['label' => 'Revision Requested / Semak Semula', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
        'sent' => ['label' => 'Sent — Awaiting Approval', 'class' => 'bg-orange-50 text-orange-700 border-orange-200'],
        default => ['label' => 'Estimate Ready', 'class' => 'bg-gray-100 text-gray-700 border-gray-200'],
    };

    $customerName = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_name ?? 'Customer')
        : ($jobCard->appointment?->user?->name ?? $jobCard->vehicle?->owner?->name ?? 'Customer');
    $customerContact = ($jobCard->appointment?->is_walkin)
        ? ($jobCard->appointment?->walkin_contact ?? '—')
        : ($jobCard->appointment?->user?->contact_no ?? $jobCard->vehicle?->owner?->contact_no ?? '—');
    $plate = $jobCard->vehicle?->plate_number ?? '—';
@endphp

<div class="w-full max-w-3xl mx-auto space-y-5">

    @if(session('success'))
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-sm font-semibold shadow-sm">
        {{ session('success') }}
    </div>
    @endif

    @if(session('error'))
    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-sm font-semibold shadow-sm">
        {{ session('error') }}
    </div>
    @endif

    @if($errors->any())
    <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-900 text-xs space-y-1 shadow-sm">
        @foreach($errors->all() as $err)
        <p>{{ $err }}</p>
        @endforeach
    </div>
    @endif

    {{-- Top Utility Bar --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <div class="text-xs font-semibold text-slate-500">
            Online Estimate Portal &bull; Valid 14 Days
        </div>
        <button type="button" onclick="window.print()"
            class="inline-flex items-center gap-1.5 text-xs font-semibold bg-white border border-gray-200 text-gray-700 px-3.5 py-2 rounded-xl hover:bg-gray-50 transition shadow-sm">
            Print Sebut Harga
        </button>
    </div>

    {{-- Interactive Decision Card --}}
    @if($jobCard->quote_status === 'approved')
    <div class="bg-emerald-50 border-2 border-emerald-200 rounded-xl p-5 text-sm text-emerald-900 shadow-sm">
        <p class="font-extrabold text-base">Estimate Approved / Diluluskan</p>
        <p class="text-xs mt-1">
            Approved by <strong>{{ $jobCard->quote_approved_by ?? $customerName }}</strong>
            @if($jobCard->quote_responded_at)
            on {{ $jobCard->quote_responded_at->format('d M Y, H:i') }}
            @endif
        </p>
        @if($jobCard->quote_customer_note)
        <p class="text-xs italic mt-1.5">"{{ $jobCard->quote_customer_note }}"</p>
        @endif
    </div>
    @elseif($jobCard->current_stage === 'completed')
    <div class="bg-slate-50 border border-slate-200 rounded-xl p-5 text-sm text-slate-700 shadow-sm">
        <p class="font-bold">Work Order Completed</p>
        <p class="text-xs mt-1">This job card has already been completed.</p>
    </div>
    @else
    <div class="bg-white rounded-xl border-2 border-orange-200 shadow-sm p-6" x-data="{ showReject: false }">
        <div class="mb-4">
            <span class="inline-flex items-center text-[11px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-orange-50 text-orange-700 border border-orange-200 mb-2">
                Customer Approval Required
            </span>
            <h2 class="text-lg font-extrabold text-gray-900">Approve Repair Estimate (RM {{ number_format($estTotal, 2) }})</h2>
            <p class="text-xs text-gray-500 mt-0.5">
                Confirm your name below to approve the listed parts &amp; labour for <strong>{{ $plate }}</strong>, or request a revision.
            </p>
        </div>

        <form method="POST" action="{{ $respondUrl }}" class="space-y-4">
            @csrf
            <div>
                <label for="signer_name" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Your Name / Authorised Approver *</label>
                <input id="signer_name" type="text" name="signer_name" value="{{ old('signer_name', $customerName) }}" required maxlength="100"
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500 bg-white">
            </div>

            <div class="flex items-center gap-3 flex-wrap">
                <button type="submit" name="decision" value="approved"
                    class="inline-flex items-center gap-2 bg-emerald-600 text-white px-5 py-2.5 rounded-xl text-xs font-bold hover:bg-emerald-700 transition shadow-sm">
                    Approve Estimate &amp; Proceed with Repair
                </button>

                <button type="button" @click="showReject = !showReject"
                    class="inline-flex items-center gap-1.5 bg-white border border-rose-200 text-rose-700 px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-rose-50 transition">
                    Request Revision
                </button>
            </div>

            <div x-show="showReject" x-transition class="pt-4 border-t border-gray-100 space-y-3" style="display:none">
                <div>
                    <label for="customer_note" class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Revision Note / Reason (Optional)</label>
                    <textarea id="customer_note" name="customer_note" rows="2" maxlength="500"
                        placeholder="e.g. Please quote aftermarket brake pads instead of OEM."
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-rose-500 bg-white">{{ old('customer_note') }}</textarea>
                </div>
                <button type="submit" name="decision" value="rejected"
                    class="bg-rose-600 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-rose-700 transition shadow-sm">
                    Submit Revision Request
                </button>
            </div>
        </form>
    </div>
    @endif

    {{-- Official Printable Estimate Sheet --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-6 md:p-10">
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

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="p-4 bg-gray-50 rounded-xl border border-gray-100">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-1">Prepared For</p>
                <p class="text-sm font-bold text-gray-900">{{ $customerName }}</p>
                <p class="text-xs text-gray-500 mt-0.5">Contact: {{ $customerContact }}</p>
            </div>
            <div class="p-4 bg-gray-50 rounded-xl border border-gray-100">
                <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400 mb-1">Vehicle &amp; Job Reference</p>
                <p class="text-sm font-bold text-gray-900 font-mono">{{ $plate }}</p>
                <p class="text-xs text-gray-600 mt-0.5">
                    {{ $jobCard->vehicle?->brand ?? '' }} {{ $jobCard->vehicle?->model ?? '' }}
                    @if($jobCard->vehicle?->year) ({{ $jobCard->vehicle->year }}) @endif
                </p>
                <p class="text-xs text-gray-500 mt-0.5">
                    Job Card #{{ $jobCard->id }} &bull; Technician: {{ $jobCard->staff?->name ?? 'Unassigned' }}
                </p>
            </div>
        </div>

        <div class="mb-6 p-4 bg-amber-50/50 border border-amber-200/70 rounded-xl">
            <p class="text-[11px] font-bold uppercase tracking-wider text-amber-800 mb-1">Diagnosis &amp; Inspection Findings</p>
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

        <div class="mb-6">
            <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500 mb-2">Estimated Breakdown (Parts &amp; Labour)</h3>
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

        <div class="flex justify-end mb-6">
            <div class="w-full max-w-xs space-y-1.5 text-xs">
                <div class="flex justify-between text-gray-600">
                    <span>Parts Subtotal</span>
                    <span>RM {{ number_format($partsCost, 2) }}</span>
                </div>
                <div class="flex justify-between text-gray-600">
                    <span>Labour &amp; Service Subtotal</span>
                    <span>RM {{ number_format($labourCost, 2) }}</span>
                </div>
                <div class="flex justify-between text-base font-extrabold text-blue-700 pt-2 border-t border-gray-200">
                    <span>Estimated Total</span>
                    <span>RM {{ number_format($estTotal, 2) }}</span>
                </div>
            </div>
        </div>

        <p class="border-t border-gray-200 pt-4 text-[11px] text-gray-500 leading-relaxed">
            <strong>Terms / Terma:</strong> This quotation excludes SST (if applicable) and covers the inspected scope listed above.
            Any additional hidden defects discovered after disassembly will require further customer approval before work proceeds.
        </p>
    </div>
</div>
@endsection
