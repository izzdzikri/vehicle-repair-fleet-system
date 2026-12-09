@extends('layouts.app')

@section('title', 'Stock Movement Ledger')

@section('content')
@php
    $inventoryRoute = match (auth()->user()->role) {
        'admin' => route('admin.spare-parts.index'),
        'coordinator' => route('coordinator.inventory'),
        default => route('staff.inventory'),
    };
    $jobCardPrefix = match (auth()->user()->role) {
        'admin' => '/admin/job-cards',
        'coordinator' => '/coordinator/job-cards',
        default => '/staff/job-cards',
    };
@endphp

<div>
    <div class="flex justify-between items-center mb-6 flex-wrap gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">Stock Movement Ledger</h2>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-gray-100 text-gray-700 border border-gray-200">
                    {{ number_format($movementsCount) }} entries
                </span>
            </div>
            <p class="text-sm text-gray-500 mt-1">Full audit trail of part usage, returns, purchase order receipts, and stocktakes</p>
        </div>
        <a href="{{ $inventoryRoute }}"
            class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-2">
            <i data-lucide="arrow-left" class="w-4 h-4" aria-hidden="true"></i> Back to Inventory
        </a>
    </div>

    {{-- Summary Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-5">
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Filtered Movements</p>
            <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ number_format($movementsCount) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total Stock In</p>
            <p class="text-2xl font-extrabold text-emerald-600 mt-1">+{{ number_format($totalIn) }}</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Total Stock Out</p>
            <p class="text-2xl font-extrabold text-rose-600 mt-1">-{{ number_format($totalOut) }}</p>
        </div>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('inventory.movements') }}" class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm mb-5 flex flex-wrap gap-2.5 items-end">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Search</label>
            <input type="text" name="search" value="{{ $search }}" placeholder="Part name, SKU, or reason..."
                class="w-full border border-gray-200 rounded-lg px-3 py-2 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20">
        </div>
        <div class="min-w-[180px]">
            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Spare Part</label>
            <select name="spare_part_id" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-xs bg-white">
                <option value="">All Parts</option>
                @foreach($parts as $partOption)
                <option value="{{ $partOption->id }}" {{ (string) $sparePartId === (string) $partOption->id ? 'selected' : '' }}>
                    {{ $partOption->name }} ({{ $partOption->part_number }})
                </option>
                @endforeach
            </select>
        </div>
        <div class="min-w-[160px]">
            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Movement Type</label>
            <select name="type" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-xs bg-white">
                <option value="">All Types</option>
                @foreach($types as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" {{ $type === $typeKey ? 'selected' : '' }}>{{ $typeLabel }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">From</label>
            <input type="date" name="from" value="{{ $from }}" class="border border-gray-200 rounded-lg px-3 py-2 text-xs bg-white">
        </div>
        <div>
            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">To</label>
            <input type="date" name="to" value="{{ $to }}" class="border border-gray-200 rounded-lg px-3 py-2 text-xs bg-white">
        </div>
        <div class="flex items-center gap-2">
            <button type="submit" class="bg-slate-900 text-white px-4 py-2 rounded-lg text-xs font-semibold hover:bg-slate-800 transition">
                Filter
            </button>
            @if($search || $sparePartId || $type || $from || $to)
            <a href="{{ route('inventory.movements') }}" class="px-3.5 py-2 rounded-lg text-xs font-semibold border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">
                Clear
            </a>
            @endif
        </div>
    </form>

    {{-- Ledger Table --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-gray-50/80 text-xs font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-100">
                        <th scope="col" class="px-5 py-3.5">Date / Time</th>
                        <th scope="col" class="px-5 py-3.5">Part</th>
                        <th scope="col" class="px-5 py-3.5">Type</th>
                        <th scope="col" class="px-5 py-3.5">Change</th>
                        <th scope="col" class="px-5 py-3.5">Stock Balance</th>
                        <th scope="col" class="px-5 py-3.5">Unit Cost</th>
                        <th scope="col" class="px-5 py-3.5">Reason / Reference</th>
                        <th scope="col" class="px-5 py-3.5">Performed By</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($movements as $movement)
                    @php
                        $isPositive = $movement->quantity_change > 0;
                        $badgeClass = match ($movement->type) {
                            'po_receive', 'manual_add', 'job_card_return', 'initial' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                            'job_card_use', 'manual_deduct' => 'bg-rose-50 text-rose-700 border-rose-200',
                            default => 'bg-amber-50 text-amber-700 border-amber-200',
                        };
                    @endphp
                    <tr class="hover:bg-gray-50/60 transition">
                        <td class="px-5 py-3.5 text-xs text-gray-600 whitespace-nowrap">
                            <p class="font-semibold text-gray-900">{{ $movement->created_at->format('d M Y') }}</p>
                            <p class="text-gray-400">{{ $movement->created_at->format('H:i') }}</p>
                        </td>
                        <td class="px-5 py-3.5">
                            @if($movement->sparePart)
                            <p class="font-bold text-sm text-gray-900">{{ $movement->sparePart->name }}</p>
                            <span class="font-mono text-[11px] text-gray-500">{{ $movement->sparePart->part_number }}</span>
                            @else
                            <span class="text-xs text-gray-400 italic">Deleted part</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 whitespace-nowrap">
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-md border {{ $badgeClass }}">
                                {{ $movement->type_label }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 whitespace-nowrap">
                            <span class="font-bold text-sm {{ $isPositive ? 'text-emerald-600' : 'text-rose-600' }}">
                                {{ $isPositive ? '+' . $movement->quantity_change : $movement->quantity_change }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-semibold text-gray-700 whitespace-nowrap">
                            {{ $movement->stock_before }} &rarr; <span class="text-gray-900 font-bold">{{ $movement->stock_after }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-xs text-gray-700 whitespace-nowrap">
                            {{ $movement->unit_cost !== null ? 'RM ' . number_format((float) $movement->unit_cost, 2) : '—' }}
                        </td>
                        <td class="px-5 py-3.5 text-xs text-gray-700">
                            <p>{{ $movement->reason ?: '—' }}</p>
                            @if($movement->reference_type === 'job_card' && $movement->reference_id)
                            <a href="{{ $jobCardPrefix }}/{{ $movement->reference_id }}" class="text-blue-600 hover:underline font-semibold mt-0.5 inline-block">
                                Job Card #{{ $movement->reference_id }}
                            </a>
                            @elseif($movement->reference_type === 'purchase_order' && $movement->reference_id)
                            <span class="text-purple-700 font-semibold mt-0.5 inline-block">
                                PO-{{ str_pad((string) $movement->reference_id, 5, '0', STR_PAD_LEFT) }}
                            </span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-xs text-gray-700 whitespace-nowrap">
                            {{ $movement->performer?->name ?? 'System' }}
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="py-10 text-center text-gray-400 text-sm">No stock movements recorded yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($movements->hasPages())
        <div class="px-4 py-3 border-t">
            {{ $movements->links() }}
        </div>
        @endif
    </div>
</div>
@endsection
