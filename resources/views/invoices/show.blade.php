@extends('layouts.app')
@section('page-title', 'Invoice ' . $invoice->invoice_number)

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    @php
        $backPrefix = match(auth()->user()->role) {
            'admin' => '/admin', 'staff' => '/staff', 'coordinator' => '/coordinator',
            'corporate' => '/client', default => '/customer',
        };
        $jc = $invoice->jobCard;
        $rawInvPhone = ($jc?->appointment?->is_walkin)
            ? ($jc?->appointment?->walkin_contact ?? null)
            : ($jc?->appointment?->user?->contact_no ?? $jc?->vehicle?->owner?->contact_no);
        $invDigits = $rawInvPhone ? preg_replace('/\D+/', '', $rawInvPhone) : '';
        if ($invDigits !== '') {
            if (str_starts_with($invDigits, '0')) {
                $invDigits = '60' . substr($invDigits, 1);
            } elseif (!str_starts_with($invDigits, '60')) {
                $invDigits = '60' . $invDigits;
            }
        }
        $invWaPhone = strlen($invDigits) >= 10 ? $invDigits : null;
        $invPlate = $jc?->vehicle?->plate_number ?? 'your vehicle';
        $invAmount = number_format((float) $invoice->total, 2);
        $invWaText = "Hi, Invoice {$invoice->invoice_number} for {$invPlate} is ready. Total: RM {$invAmount} (Status: " . strtoupper($invoice->status) . ").";
        $invWaUrl = $invWaPhone ? "https://wa.me/{$invWaPhone}?text=" . rawurlencode($invWaText) : null;
    @endphp
    <div class="flex justify-between items-center no-print flex-wrap gap-3">
        <a href="{{ $backPrefix }}/invoices" class="inline-flex items-center gap-1.5 text-xs font-semibold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm transition">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Invoices
        </a>
        <div class="flex items-center gap-2 flex-wrap">
            @if($invWaUrl && in_array(auth()->user()->role, ['admin','staff','coordinator']))
            <a href="{{ $invWaUrl }}" target="_blank" rel="noopener"
                class="flex items-center gap-1.5 text-xs font-semibold bg-emerald-600 text-white px-3.5 py-2 rounded-xl hover:bg-emerald-700 transition shadow-sm">
                <i data-lucide="message-circle" class="w-3.5 h-3.5" aria-hidden="true"></i> WhatsApp Customer
            </a>
            @endif
            @if(in_array(auth()->user()->role, ['admin','staff']) && $invoice->status !== 'void')
            <form method="POST" action="{{ $backPrefix }}/invoices/{{ $invoice->id }}/resend">
                @csrf
                <button type="submit" class="flex items-center gap-1.5 text-xs font-semibold bg-slate-900 text-white px-3.5 py-2 rounded-xl hover:bg-slate-800 transition shadow-sm">
                    <i data-lucide="mail" class="w-3.5 h-3.5" aria-hidden="true"></i> Email Invoice
                </button>
            </form>
            @endif
            <a href="{{ $backPrefix }}/invoices/{{ $invoice->id }}/pdf"
                class="flex items-center gap-1.5 text-xs font-semibold bg-emerald-600 text-white px-3.5 py-2 rounded-xl hover:bg-emerald-700 transition shadow-sm">
                <i data-lucide="download" class="w-3.5 h-3.5" aria-hidden="true"></i> Download PDF
            </a>
            <button onclick="window.print()" class="flex items-center gap-1.5 text-xs font-semibold bg-white border border-gray-200 text-gray-700 px-3.5 py-2 rounded-xl hover:bg-gray-50 transition shadow-sm">
                <i data-lucide="printer" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i> Print
            </button>
        </div>
    </div>


    {{-- Invoice Card --}}
    <div class="invoice-sheet bg-white rounded-xl border border-gray-200/80 shadow-sm p-6 md:p-10">
        <div class="flex justify-between items-start mb-8 pb-6 border-b border-gray-100 flex-wrap gap-4">
            <div class="flex items-start gap-4">
                <img src="/images/invoice-logo.png" alt="Teraju Setia Enterprise Logo" class="h-16 w-auto object-contain shrink-0">
                <div>
                    <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">Teraju Setia Enterprise</h2>
                    <p class="text-xs text-gray-500 mt-1">No. 1, Jalan Malinja 2, Taman Perindustrian Matahari</p>
                    <p class="text-xs text-gray-500">86000 Kluang, Johor Darul Ta'zim &bull; Tel: 07-787 8728</p>
                </div>
            </div>
            <div class="text-right">
                <span class="font-mono text-base font-bold text-gray-900 bg-gray-100 px-3 py-1 rounded-lg border border-gray-200 inline-block">
                    {{ $invoice->invoice_number }}
                </span>
                <div class="mt-2">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold border
                        {{ $invoice->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                          ($invoice->status === 'partial' ? 'bg-amber-50 text-amber-700 border-amber-200' :
                          ($invoice->status === 'void' ? 'bg-gray-100 text-gray-600 border-gray-300' :
                          'bg-rose-50 text-rose-700 border-rose-200')) }}">
                        <span class="w-1.5 h-1.5 rounded-full {{ $invoice->status === 'paid' ? 'bg-emerald-500' : ($invoice->status === 'partial' ? 'bg-amber-500' : ($invoice->status === 'void' ? 'bg-gray-400' : 'bg-rose-500')) }}"></span>
                        {{ ucfirst($invoice->status) }}
                    </span>
                </div>
                <p class="text-xs text-gray-400 mt-2">Issued: {{ $invoice->created_at->format('d M Y') }}</p>
                @if($invoice->due_date)
                <p class="text-xs font-medium text-gray-600">Due: {{ $invoice->due_date->format('d M Y') }}</p>
                @endif
            </div>
        </div>

        @if($invoice->status === 'void')
        <div class="mb-6 p-4 bg-gray-100 border border-gray-300 rounded-xl text-xs text-gray-700">
            <p class="font-bold uppercase tracking-wider text-gray-900">Invoice Voided</p>
            <p class="mt-1">
                Voided{{ $invoice->voided_at ? ' on ' . $invoice->voided_at->format('d M Y, H:i') : '' }}{{ $invoice->voider ? ' by ' . $invoice->voider->name : '' }}.
                @if($invoice->void_reason) Reason: <strong>{{ $invoice->void_reason }}</strong> @endif
            </p>
        </div>
        @endif

        <div class="grid grid-cols-2 gap-6 mb-8">
            <div class="p-4 rounded-xl bg-gray-50/70 border border-gray-100">
                <p class="text-xs text-gray-400 uppercase font-bold tracking-wider mb-1">Billed To</p>
                <p class="font-bold text-base text-gray-900">{{ $invoice->customer_name }}</p>
            </div>
            <div class="p-4 rounded-xl bg-gray-50/70 border border-gray-100">
                <p class="text-xs text-gray-400 uppercase font-bold tracking-wider mb-1">Vehicle / Work Order</p>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-2 py-0.5 rounded border border-gray-200">
                        {{ $invoice->jobCard?->vehicle?->plate_number ?? '—' }}
                    </span>
                    <span class="text-xs text-gray-500">Job Card #{{ $invoice->jobCard?->id }}</span>
                    @if($invoice->jobCard?->odometer_in)
                    <span class="text-xs font-semibold text-gray-600">&bull; Odometer: {{ number_format($invoice->jobCard->odometer_in) }} km</span>
                    @endif
                </div>
                <p class="text-xs font-medium text-gray-700 mt-1">{{ $invoice->jobCard?->jobType?->name ?? $invoice->jobCard?->appointment?->service_type ?? 'Service Order' }}</p>
            </div>
        </div>

        <div class="overflow-x-auto mb-6">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-gray-50/80 text-xs font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-100">
                        <th scope="col" class="py-3 px-3">Item / Service Description</th>
                        <th scope="col" class="py-3 px-3 text-right">Qty</th>
                        <th scope="col" class="py-3 px-3 text-right">Unit Price</th>
                        <th scope="col" class="py-3 px-3 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 text-sm">
                    @foreach($invoice->jobCard->parts as $p)
                    <tr class="hover:bg-gray-50/50">
                        <td class="py-3 px-3 font-medium text-gray-900">{{ $p->sparePart->name ?? 'Part' }}</td>
                        <td class="py-3 px-3 text-right text-gray-600">{{ $p->quantity }}</td>
                        <td class="py-3 px-3 text-right text-gray-600">RM {{ number_format($p->unit_price, 2) }}</td>
                        <td class="py-3 px-3 text-right font-semibold text-gray-900">RM {{ number_format($p->quantity * $p->unit_price, 2) }}</td>
                    </tr>
                    @endforeach
                    @foreach($invoice->jobCard->labourCharges as $l)
                    <tr class="hover:bg-gray-50/50">
                        <td class="py-3 px-3 font-medium text-gray-900">
                            {{ $l->description }}
                            <span class="text-xs text-purple-600 font-semibold ml-1">(Labour)</span>
                        </td>
                        <td class="py-3 px-3 text-right text-gray-600">1</td>
                        <td class="py-3 px-3 text-right text-gray-600">RM {{ number_format($l->charge, 2) }}</td>
                        <td class="py-3 px-3 text-right font-semibold text-gray-900">RM {{ number_format($l->charge, 2) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="flex justify-end pt-4 border-t border-gray-100">
            <div class="w-80 space-y-2 text-sm">
                <div class="flex justify-between text-gray-500 text-xs">
                    <span>Subtotal</span><span class="font-semibold text-gray-700">RM {{ number_format($invoice->subtotal, 2) }}</span>
                </div>
                @if((float) $invoice->discount_amount > 0)
                <div class="flex justify-between text-emerald-700 text-xs">
                    <span>
                        Discount
                        @if($invoice->discount_reason)
                        <span class="text-gray-400">({{ $invoice->discount_reason }})</span>
                        @endif
                    </span>
                    <span class="font-semibold">- RM {{ number_format($invoice->discount_amount, 2) }}</span>
                </div>
                @endif
                <div class="flex justify-between text-gray-500 text-xs">
                    <span>Sales Tax ({{ $invoice->tax_rate }}%)</span><span class="font-semibold text-gray-700">RM {{ number_format($invoice->tax_amount, 2) }}</span>
                </div>
                <div class="flex justify-between font-bold text-gray-900 text-base pt-2 border-t border-gray-100">
                    <span>Total Due</span><span class="text-lg">RM {{ number_format($invoice->total, 2) }}</span>
                </div>
                <div class="flex justify-between text-emerald-700 font-semibold text-xs">
                    <span>Amount Paid</span><span>RM {{ number_format($invoice->amount_paid, 2) }}</span>
                </div>
                <div class="flex justify-between font-bold text-rose-600 text-sm pt-2 border-t border-gray-100">
                    <span>Outstanding Balance</span><span>RM {{ number_format($invoice->balance, 2) }}</span>
                </div>
            </div>
        </div>

        @if($invoice->next_service_km || $invoice->next_service_date)
        <div class="mt-6 p-4 bg-blue-50/70 border border-blue-200/80 rounded-xl flex items-center justify-between flex-wrap gap-3 text-xs">
            <div class="flex items-center gap-2 text-blue-900 font-bold">
                <i data-lucide="calendar-clock" class="w-4 h-4 text-blue-600" aria-hidden="true"></i>
                <span>Next Service Due / Servis Seterusnya</span>
            </div>
            <div class="flex items-center gap-4 text-blue-800 font-semibold">
                @if($invoice->next_service_km)
                <span>Mileage: {{ number_format($invoice->next_service_km) }} km</span>
                @endif
                @if($invoice->next_service_date)
                <span>Date: {{ $invoice->next_service_date->format('d M Y') }}</span>
                @endif
            </div>
        </div>
        @endif

        {{-- Signatures Block (Matches PO Invoice & provides official workshop sign-off) --}}
        <div class="signature-block grid grid-cols-2 gap-6 pt-5 border-t border-gray-100 text-xs print:pt-2 mt-6">
            <div>
                <p class="font-bold text-gray-600 uppercase tracking-wider text-[11px] mb-5 print:mb-3">Customer Signature / Acknowledgement:</p>
                <div class="border-b border-gray-300 w-44 mb-1.5"></div>
                <p class="font-bold text-gray-800">{{ $invoice->customer_name }}</p>
                <p class="text-[11px] text-gray-400">Date: ____ / ____ / ________</p>
            </div>
            <div class="text-right">
                <p class="font-bold text-gray-600 uppercase tracking-wider text-[11px] mb-5 print:mb-3">Authorized Workshop Cashier:</p>
                <div class="border-b border-gray-300 w-44 ml-auto mb-1.5"></div>
                <p class="font-bold text-gray-800">Teraju Setia Management</p>
                <p class="text-[11px] text-gray-400">Official Receipt &amp; Tax Invoice</p>
            </div>
        </div>

        {{-- Footer Note --}}
        <div class="footer-note mt-6 pt-3 border-t border-gray-100 text-center text-[10px] text-gray-400 print:mt-2 print:pt-1">
            <p>Computer-generated Official Tax Invoice &bull; Teraju Setia Enterprise &bull; Page 1 of 1</p>
        </div>
    </div>

    {{-- Payment History & Payment Recording Section --}}
    <div id="payment-section" class="payment-history-sheet bg-white rounded-xl border border-gray-200/80 shadow-sm p-6 md:p-8 print:p-4 print:mt-4 print:border-gray-200 scroll-mt-8 transition-all duration-300">
        <h3 class="text-base font-bold text-gray-900 tracking-tight mb-4">Payment Transactions History</h3>
        @forelse($invoice->payments as $pay)
        <div class="flex justify-between items-center border-b border-gray-100 py-3 text-sm">
            <div>
                <p class="font-bold text-gray-900">RM {{ number_format($pay->amount, 2) }} — <span class="font-semibold text-gray-700">{{ $pay->method_label }}</span></p>
                <p class="text-xs text-gray-500 mt-0.5">
                    {{ $pay->paid_at->format('d M Y, H:i') }}
                    @if($pay->reference_no) &bull; Ref: <span class="font-mono text-gray-700">{{ $pay->reference_no }}</span> @endif
                    @if($pay->recorder) &bull; Processed by {{ $pay->recorder->name }} @endif
                </p>
            </div>
            <span class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 rounded">
                Verified
            </span>
        </div>
        @empty
        <p class="text-gray-400 text-xs py-2">No payments recorded yet for this invoice.</p>
        @endforelse

        @if(in_array(auth()->user()->role, ['admin','staff']) && $invoice->status !== 'void' && $invoice->balance > 0)
        <form method="POST"
            action="/{{ auth()->user()->role === 'admin' ? 'admin' : 'staff' }}/invoices/{{ $invoice->id }}/payments"
            class="flex gap-3 items-end flex-wrap mt-5 pt-5 border-t border-gray-100 no-print">
            @csrf
            <div class="w-36">
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Amount (RM) *</label>
                <input type="number" name="amount" step="0.01" min="0.01" max="{{ $invoice->balance }}"
                    value="{{ $invoice->balance }}"
                    class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 shadow-sm" required>
            </div>
            <div class="w-52">
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Payment Method *</label>
                <select name="method" class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 shadow-sm">
                    @foreach(\App\Models\Payment::METHOD_LABELS as $methodKey => $methodLabel)
                    <option value="{{ $methodKey }}">{{ $methodLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex-1 min-w-44">
                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">Reference No.</label>
                <input type="text" name="reference_no" placeholder="e.g. TXN-89218 / DuitNow Ref"
                    class="w-full border border-gray-200 rounded-xl px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 shadow-sm">
            </div>
            <button type="submit"
                class="bg-emerald-600 text-white px-5 py-2.5 rounded-xl text-xs font-semibold hover:bg-emerald-700 transition shadow-sm flex items-center gap-1.5">
                <i data-lucide="check" class="w-3.5 h-3.5" aria-hidden="true"></i> Record Payment
            </button>
        </form>
        @endif

        @if(in_array(auth()->user()->role, ['admin','staff']) && auth()->user()->hasPermission('invoice.manage') && $invoice->status === 'unpaid' && (float) $invoice->amount_paid <= 0)
        <div class="mt-5 pt-5 border-t border-gray-100 no-print" x-data="{ showVoid: false }">
            <button type="button" @click="showVoid = !showVoid"
                class="text-xs font-semibold text-rose-600 hover:text-rose-800 inline-flex items-center gap-1.5">
                <i data-lucide="ban" class="w-3.5 h-3.5" aria-hidden="true"></i> Void Unpaid Invoice
            </button>
            <form x-show="showVoid" x-transition method="POST"
                action="{{ $backPrefix }}/invoices/{{ $invoice->id }}/void"
                class="mt-3 p-4 bg-rose-50/70 border border-rose-200 rounded-xl flex items-end gap-3 flex-wrap"
                style="display:none">
                @csrf
                <div class="flex-1 min-w-56">
                    <label class="block text-xs font-bold text-rose-900 uppercase tracking-wider mb-1">Reason for Voiding *</label>
                    <input type="text" name="void_reason" maxlength="255" required
                        placeholder="e.g. Discount omitted / Wrong billing party"
                        class="w-full border border-rose-200 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-rose-500">
                </div>
                <button type="submit"
                    class="bg-rose-600 text-white px-4 py-2 rounded-xl text-xs font-bold hover:bg-rose-700 transition shadow-sm">
                    Confirm Void Invoice
                </button>
            </form>
        </div>
        @endif
    </div>
</div>

<style>
#payment-section {
    scroll-margin-top: 2rem;
}
#payment-section:target {
    border-color: #2563eb !important;
    box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.2) !important;
}

@media print {
    @page {
        size: A4 portrait;
        margin: 8mm 12mm 8mm 12mm !important;
    }
    .invoice-sheet, .payment-history-sheet {
        border: none !important;
        box-shadow: none !important;
        padding: 0 !important;
        margin: 0 !important;
        width: 100% !important;
        max-width: 100% !important;
    }
    .signature-block, .footer-note, table, tr {
        break-inside: avoid !important;
        page-break-inside: avoid !important;
    }
}
</style>
@endsection