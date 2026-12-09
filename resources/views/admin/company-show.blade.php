@extends('layouts.app')
@section('page-title', $company->name . ' — Account & Billing Hub')

@section('content')
@php
    $openBalances = $openInvoices->mapWithKeys(fn ($inv) => [(string) $inv->id => round((float) $inv->balance, 2)])->all();
    $openIdStrings = $openInvoices->map(fn ($inv) => (string) $inv->id)->values()->all();
@endphp

<div class="max-w-6xl mx-auto space-y-6">

    {{-- Action Header --}}
    <div class="flex items-center justify-between flex-wrap gap-3">
        <a href="/admin/companies"
            class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-2 rounded-lg shadow-sm transition">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Companies
        </a>
        <a href="{{ route('admin.companies.statement-pdf', ['company' => $company->id, 'month' => 'all']) }}"
            class="inline-flex items-center gap-1.5 text-xs font-bold bg-slate-900 text-white px-4 py-2 rounded-xl hover:bg-slate-800 transition shadow-sm">
            <i data-lucide="file-down" class="w-4 h-4" aria-hidden="true"></i> Download Statement PDF
        </a>
    </div>

    {{-- KPI Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Fleet Vehicles</p>
            <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $vehicles->count() }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $company->representatives->count() }} registered PIC(s)</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total Billed</p>
            <p class="text-2xl font-extrabold text-gray-900 mt-1">RM {{ number_format($totalBilled, 2) }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $invoices->count() }} non-void invoice(s)</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total Collected</p>
            <p class="text-2xl font-extrabold text-emerald-600 mt-1">RM {{ number_format($totalPaid, 2) }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $invoices->where('status', 'paid')->count() }} settled invoice(s)</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Outstanding Balance</p>
            <p class="text-2xl font-extrabold {{ $outstandingBalance > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-1">
                RM {{ number_format($outstandingBalance, 2) }}
            </p>
            <p class="text-xs {{ $overdueBalance > 0 ? 'text-rose-600 font-semibold' : 'text-gray-500' }} mt-1">
                @if($overdueBalance > 0)
                    RM {{ number_format($overdueBalance, 2) }} past due
                @else
                    {{ $openInvoices->count() }} open invoice(s)
                @endif
            </p>
        </div>
    </div>

    {{-- Company Profile & Representatives --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-6">
        <div class="flex items-start justify-between mb-6 pb-4 border-b border-gray-100 flex-wrap gap-2">
            <div>
                <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">{{ $company->name }}</h2>
                <div class="flex items-center gap-2 mt-1">
                    <span class="text-xs font-semibold uppercase tracking-wider text-gray-400">Reg No:</span>
                    <span class="font-mono text-xs font-bold bg-gray-100 text-gray-800 px-2 py-0.5 rounded border border-gray-200">
                        {{ $company->registration_no ?? 'Unregistered' }}
                    </span>
                </div>
            </div>
            <span class="px-2.5 py-1 bg-blue-50 text-blue-700 border border-blue-200 rounded-full text-xs font-bold">
                {{ $company->representatives->count() }} active PIC(s)
            </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
            <div class="bg-gray-50/70 border border-gray-200/80 rounded-xl p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-1">Primary PIC</p>
                <p class="text-sm font-bold text-gray-900">{{ $company->person_in_charge ?? '—' }}</p>
            </div>
            <div class="bg-gray-50/70 border border-gray-200/80 rounded-xl p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-1">Direct Phone</p>
                <p class="text-sm font-bold text-gray-900 font-mono">{{ $company->phone ?? '—' }}</p>
            </div>
            <div class="bg-gray-50/70 border border-gray-200/80 rounded-xl p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-1">Billing Email</p>
                <p class="text-sm font-bold text-gray-900 font-mono">{{ $company->email ?? '—' }}</p>
            </div>
            <div class="bg-gray-50/70 border border-gray-200/80 rounded-xl p-4">
                <p class="text-xs font-bold uppercase tracking-wider text-gray-400 mb-1">Physical Address</p>
                <p class="text-sm font-medium text-gray-700">{{ $company->address ?? '—' }}</p>
            </div>
        </div>

        <div class="pt-4 border-t border-gray-100">
            <div class="flex justify-between items-center mb-4">
                <h3 class="text-base font-bold text-gray-900">Registered Representatives &amp; PICs</h3>
                <span class="text-xs font-semibold text-gray-500">{{ $company->representatives->count() }} total users</span>
            </div>

            @if($company->representatives->count())
            <div class="overflow-x-auto border border-gray-200/80 rounded-xl">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50/75 border-b border-gray-200">
                        <tr class="text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th scope="col" class="py-3 px-4">Representative Name</th>
                            <th scope="col" class="py-3 px-4">Email</th>
                            <th scope="col" class="py-3 px-4">Contact</th>
                            <th scope="col" class="py-3 px-4 text-right">Account Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($company->representatives as $rep)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="py-3 px-4 font-bold">
                                <a href="/admin/users/{{ $rep->id }}"
                                    class="text-blue-600 hover:text-blue-800 hover:underline inline-flex items-center gap-1">
                                    {{ $rep->name }}
                                </a>
                            </td>
                            <td class="py-3 px-4 text-xs font-mono text-gray-600">{{ $rep->email }}</td>
                            <td class="py-3 px-4 text-xs font-mono text-gray-600">{{ $rep->contact_no ?? '—' }}</td>
                            <td class="py-3 px-4 text-right">
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold
                                    {{ $rep->status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                                    {{ ucfirst($rep->status) }}
                                </span>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @else
            <p class="text-gray-400 text-sm py-4 text-center">No corporate representatives linked to this company record yet.</p>
            @endif
        </div>
    </div>

    {{-- Corporate Billing & Consolidated Batch Settlement --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-6"
        x-data='{
            balances: @json($openBalances),
            openIds: @json($openIdStrings),
            selectedIds: [],
            get selectedTotal() {
                return this.selectedIds.reduce((sum, id) => sum + Number(this.balances[id] || 0), 0);
            },
            get allSelected() {
                return this.openIds.length > 0 && this.selectedIds.length === this.openIds.length;
            },
            toggleAll(checked) {
                this.selectedIds = checked ? [...this.openIds] : [];
            }
        }'>
        <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
            <div>
                <h3 class="text-base font-bold text-gray-900">Corporate Billing &amp; Consolidated Batch Settlement</h3>
                <p class="text-xs text-gray-500 mt-0.5">Select multiple open invoices to settle in full or allocate a lump-sum payment oldest-due first</p>
            </div>
            @if($openInvoices->isNotEmpty())
            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200">
                {{ $openInvoices->count() }} open invoice(s) &bull; RM {{ number_format($outstandingBalance, 2) }} due
            </span>
            @endif
        </div>

        @if($openInvoices->isNotEmpty())
        <form method="POST" action="{{ route('admin.companies.batch-payment', $company) }}"
            class="mb-5 p-4 rounded-xl bg-slate-50 border border-slate-200/90 space-y-3">
            @csrf
            <template x-for="invId in selectedIds" :key="invId">
                <input type="hidden" name="invoice_ids[]" :value="invId">
            </template>

            <div class="flex items-center justify-between flex-wrap gap-2 pb-2 border-b border-slate-200">
                <div class="text-xs font-semibold text-slate-700">
                    Selected: <span class="font-extrabold text-slate-900" x-text="selectedIds.length"></span> invoice(s)
                    &bull; Combined Balance: <span class="font-extrabold text-blue-700">RM <span x-text="selectedTotal.toFixed(2)"></span></span>
                </div>
                <div class="flex items-center gap-2">
                    <button type="button" @click="toggleAll(true)" class="text-xs font-semibold text-blue-600 hover:underline">Select All Open</button>
                    <span class="text-slate-300">|</span>
                    <button type="button" @click="toggleAll(false)" class="text-xs font-semibold text-gray-500 hover:underline">Clear</button>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Payment Method *</label>
                    <select name="method" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white">
                        @foreach(\App\Models\Payment::METHOD_LABELS as $mKey => $mLabel)
                        <option value="{{ $mKey }}" {{ $mKey === 'bank_transfer' ? 'selected' : '' }}>{{ $mLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Lump-Sum RM (Blank = Full)</label>
                    <input type="number" name="amount" step="0.01" min="0.01" placeholder="Auto settle full balance"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">IBG / Cheque Reference</label>
                    <input type="text" name="reference_no" maxlength="100" placeholder="e.g. IBG-2026-0041"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white font-mono">
                </div>
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Payment Date</label>
                    <input type="date" name="paid_at" value="{{ now()->toDateString() }}"
                        class="w-full border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white">
                </div>
                <div>
                    <button type="submit" :disabled="selectedIds.length === 0"
                        :class="selectedIds.length === 0 ? 'opacity-50 cursor-not-allowed bg-slate-400' : 'bg-emerald-600 hover:bg-emerald-700'"
                        class="w-full text-white px-4 py-2 rounded-lg text-xs font-bold transition shadow-sm">
                        Record Batch Payment
                    </button>
                </div>
            </div>
        </form>
        @endif

        <div class="overflow-x-auto border border-gray-200/80 rounded-xl">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50/80 text-[11px] font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-200">
                    <tr>
                        <th scope="col" class="py-3 px-3 w-10">
                            @if($openInvoices->isNotEmpty())
                            <input type="checkbox" :checked="allSelected" @change="toggleAll($event.target.checked)"
                                aria-label="Select all open invoices" class="rounded border-gray-300">
                            @endif
                        </th>
                        <th scope="col" class="py-3 px-3">Invoice #</th>
                        <th scope="col" class="py-3 px-3">Vehicle Plate</th>
                        <th scope="col" class="py-3 px-3">Issued</th>
                        <th scope="col" class="py-3 px-3">Due Date</th>
                        <th scope="col" class="py-3 px-3">Status</th>
                        <th scope="col" class="py-3 px-3 text-right">Total</th>
                        <th scope="col" class="py-3 px-3 text-right">Paid</th>
                        <th scope="col" class="py-3 px-3 text-right">Balance Due</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($invoices as $inv)
                    @php
                        $isOpen = in_array($inv->status, ['unpaid', 'partial'], true) && (float) $inv->balance > 0;
                    @endphp
                    <tr class="hover:bg-gray-50/70 transition">
                        <td class="py-3 px-3">
                            @if($isOpen)
                            <input type="checkbox" value="{{ (string) $inv->id }}" x-model="selectedIds"
                                aria-label="Select {{ $inv->invoice_number }}" class="rounded border-gray-300">
                            @endif
                        </td>
                        <td class="py-3 px-3 font-mono font-bold">
                            <a href="/admin/invoices/{{ $inv->id }}" class="text-blue-600 hover:underline">
                                {{ $inv->invoice_number }}
                            </a>
                        </td>
                        <td class="py-3 px-3 font-mono font-semibold text-gray-800">
                            {{ $inv->jobCard?->vehicle?->plate_number ?? '—' }}
                        </td>
                        <td class="py-3 px-3 text-gray-600">{{ $inv->created_at->format('d M Y') }}</td>
                        <td class="py-3 px-3 text-gray-600">{{ $inv->due_date ? $inv->due_date->format('d M Y') : '—' }}</td>
                        <td class="py-3 px-3">
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold border
                                {{ $inv->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                  ($inv->status === 'partial' ? 'bg-amber-50 text-amber-700 border-amber-200' :
                                  'bg-rose-50 text-rose-700 border-rose-200') }}">
                                {{ ucfirst($inv->status) }}
                            </span>
                        </td>
                        <td class="py-3 px-3 text-right font-semibold text-gray-900">RM {{ number_format((float) $inv->total, 2) }}</td>
                        <td class="py-3 px-3 text-right text-emerald-700 font-semibold">RM {{ number_format((float) $inv->amount_paid, 2) }}</td>
                        <td class="py-3 px-3 text-right font-bold {{ $inv->balance > 0 ? 'text-rose-600' : 'text-gray-500' }}">
                            RM {{ number_format((float) $inv->balance, 2) }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="9" class="py-8 text-center text-gray-400">No invoices recorded for this company yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Fleet Vehicles --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-6">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-base font-bold text-gray-900">Company Fleet Vehicles</h3>
            <span class="text-xs font-semibold text-gray-500">{{ $vehicles->count() }} asset(s)</span>
        </div>

        @if($vehicles->isNotEmpty())
        <div class="overflow-x-auto border border-gray-200/80 rounded-xl">
            <table class="w-full text-left text-xs">
                <thead class="bg-gray-50/75 border-b border-gray-200 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th scope="col" class="py-3 px-4">Plate Number</th>
                        <th scope="col" class="py-3 px-4">Vehicle Make &amp; Model</th>
                        <th scope="col" class="py-3 px-4">Owner / PIC</th>
                        <th scope="col" class="py-3 px-4 text-right">Mileage</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($vehicles as $vehicle)
                    <tr class="hover:bg-gray-50/80 transition">
                        <td class="py-3 px-4 font-mono font-bold">
                            <a href="/admin/vehicles/{{ $vehicle->id }}" class="text-blue-600 hover:underline">
                                {{ $vehicle->plate_number }}
                            </a>
                        </td>
                        <td class="py-3 px-4 text-gray-800 font-medium">
                            {{ $vehicle->brand }} {{ $vehicle->model }}
                            @if($vehicle->year) ({{ $vehicle->year }}) @endif
                        </td>
                        <td class="py-3 px-4 text-gray-600">{{ $vehicle->owner?->name ?? '—' }}</td>
                        <td class="py-3 px-4 text-right font-mono text-gray-700">{{ number_format((int) $vehicle->mileage) }} km</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
        <p class="text-gray-400 text-sm py-4 text-center">No vehicles registered under this company's representatives yet.</p>
        @endif
    </div>

</div>
@endsection
