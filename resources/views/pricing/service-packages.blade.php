@extends('layouts.app')
@section('page-title', 'Service Packages & Bundles')

@section('content')
<div x-data="{
    showModal: false,
    isEdit: false,
    formAction: '{{ route('pricing.service-packages.store') }}',
    pkg: {
        name: '',
        category: 'Periodic Service',
        description: '',
        labour_description: '',
        labour_charge: '0.00',
        items: [{ spare_part_id: '', quantity: 1 }]
    },
    openCreate() {
        this.isEdit = false;
        this.formAction = '{{ route('pricing.service-packages.store') }}';
        this.pkg = {
            name: '',
            category: 'Periodic Service',
            description: '',
            labour_description: '',
            labour_charge: '0.00',
            items: [{ spare_part_id: '', quantity: 1 }]
        };
        this.showModal = true;
    },
    openEdit(p) {
        this.isEdit = true;
        this.formAction = '/pricing/service-packages/' + p.id;
        this.pkg = {
            name: p.name,
            category: p.category,
            description: p.description || '',
            labour_description: p.labour_description || '',
            labour_charge: p.labour_charge,
            items: (p.items && p.items.length > 0) ? p.items : [{ spare_part_id: '', quantity: 1 }]
        };
        this.showModal = true;
    },
    addRow() {
        this.pkg.items.push({ spare_part_id: '', quantity: 1 });
    },
    removeRow(idx) {
        if (this.pkg.items.length > 1) {
            this.pkg.items.splice(idx, 1);
        } else {
            this.pkg.items[0] = { spare_part_id: '', quantity: 1 };
        }
    }
}">

    <div class="flex justify-between items-center mb-5 flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">Service Packages &amp; Repair Bundles</h2>
            <p class="text-xs font-medium text-gray-500 mt-0.5">Bundle common spare parts and labour into 1-click presets for technicians and service advisors</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('pricing.job-types') }}"
                class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-lg text-xs font-bold hover:bg-gray-50 flex items-center gap-2 shadow-sm transition">
                <i data-lucide="list-checks" class="w-4 h-4 text-gray-500" aria-hidden="true"></i> Job Types
            </a>
            <button type="button" @click="openCreate()"
                class="bg-slate-900 text-white px-4 py-2.5 rounded-lg text-xs font-bold hover:bg-slate-800 flex items-center gap-2 shadow-sm transition">
                <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i> New Service Package
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @forelse($packages as $package)
        @php
            $canFulfill = $package->hasSufficientStock();
            $itemsJson = $package->items->map(fn ($item) => [
                'spare_part_id' => (string) $item->spare_part_id,
                'quantity' => (int) $item->quantity,
            ])->values()->all();
            $editPayload = [
                'id' => $package->id,
                'name' => $package->name,
                'category' => $package->category,
                'description' => $package->description,
                'labour_description' => $package->labour_description,
                'labour_charge' => number_format((float) $package->labour_charge, 2, '.', ''),
                'items' => $itemsJson,
            ];
        @endphp
        <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-5 flex flex-col justify-between {{ ! $package->is_active ? 'opacity-75 bg-gray-50/70' : '' }}">
            <div>
                <div class="flex items-start justify-between gap-2 mb-3">
                    <div>
                        <span class="inline-block text-[11px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 mb-1.5">
                            {{ $package->category }}
                        </span>
                        <h3 class="text-base font-extrabold text-gray-900">{{ $package->name }}</h3>
                    </div>
                    <span class="text-[11px] font-bold px-2.5 py-0.5 rounded-full border shrink-0 {{ $package->is_active ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-gray-100 text-gray-600 border-gray-200' }}">
                        {{ $package->is_active ? 'Active' : 'Inactive' }}
                    </span>
                </div>

                @if($package->description)
                <p class="text-xs text-gray-500 mb-3">{{ $package->description }}</p>
                @endif

                <div class="space-y-1.5 mb-4">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-gray-400">Included Parts ({{ $package->items->count() }})</p>
                    @forelse($package->items as $item)
                    @php
                        $partStock = (int) ($item->sparePart?->stock ?? 0);
                        $enough = $partStock >= $item->quantity;
                    @endphp
                    <div class="flex items-center justify-between text-xs bg-gray-50 px-3 py-1.5 rounded-lg border border-gray-100 gap-2">
                        <span class="font-medium text-gray-800 truncate">
                            <span class="font-bold text-slate-900">{{ $item->quantity }}&times;</span>
                            {{ $item->sparePart?->name ?? 'Deleted part' }}
                        </span>
                        <span class="text-[11px] font-semibold shrink-0 {{ $enough ? 'text-emerald-700' : 'text-rose-600' }}">
                            {{ $enough ? "Stock: {$partStock}" : "Low ({$partStock})" }}
                        </span>
                    </div>
                    @empty
                    <p class="text-xs text-gray-400 italic">Labour-only package (no parts)</p>
                    @endforelse
                </div>

                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200/80 text-xs space-y-1 mb-4">
                    <div class="flex justify-between text-gray-600">
                        <span>Parts Value</span>
                        <span class="font-semibold">RM {{ number_format($package->parts_total, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-gray-600">
                        <span>Labour ({{ $package->labour_description ?: 'Package Service' }})</span>
                        <span class="font-semibold">RM {{ number_format((float) $package->labour_charge, 2) }}</span>
                    </div>
                    <div class="flex justify-between text-sm font-extrabold text-slate-900 pt-1.5 border-t border-slate-200">
                        <span>Estimated Bundle Total</span>
                        <span>RM {{ number_format($package->estimated_total, 2) }}</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-between gap-2 pt-3 border-t border-gray-100 flex-wrap">
                <span class="text-[11px] font-semibold {{ $canFulfill ? 'text-emerald-700' : 'text-rose-600' }}">
                    {{ $canFulfill ? 'Ready for 1-click apply' : 'Stock short on 1+ items' }}
                </span>

                <div class="flex items-center gap-1.5">
                    <button type="button"
                        @click='openEdit(@json($editPayload))'
                        class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-2.5 py-1.5 rounded-lg transition">
                        Edit
                    </button>

                    <form method="POST" action="{{ route('pricing.service-packages.toggle', $package) }}" class="inline">
                        @csrf @method('PATCH')
                        <button type="submit"
                            class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-2.5 py-1.5 rounded-lg transition">
                            {{ $package->is_active ? 'Disable' : 'Enable' }}
                        </button>
                    </form>

                    <form method="POST" action="{{ route('pricing.service-packages.destroy', $package) }}" class="inline"
                        onsubmit="return confirmSubmit(event, {title:'Delete service package?', message:'Delete {{ addslashes($package->name) }}? Existing job cards already billed will keep their lines.', confirmLabel:'Delete Package'})">
                        @csrf @method('DELETE')
                        <button type="submit"
                            class="text-xs font-semibold bg-white border border-gray-200 text-rose-600 hover:bg-rose-50 px-2.5 py-1.5 rounded-lg transition">
                            Delete
                        </button>
                    </form>
                </div>
            </div>
        </div>
        @empty
        <div class="md:col-span-2 xl:col-span-3 bg-white rounded-xl border border-gray-200/80 p-10 text-center">
            <p class="text-sm font-bold text-gray-800">No service packages created yet</p>
            <p class="text-xs text-gray-500 mt-1 mb-4">Bundle oil changes, filters, and brake kits with fixed labour rates for instant job-card setup.</p>
            <button type="button" @click="openCreate()"
                class="bg-slate-900 text-white px-4 py-2 rounded-lg text-xs font-bold hover:bg-slate-800 transition">
                Create First Package
            </button>
        </div>
        @endforelse
    </div>

    {{-- Create / Edit Modal --}}
    <div x-show="showModal" x-transition.opacity
        @keydown.escape.window="if (showModal) showModal = false"
        role="dialog" aria-modal="true"
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4 overflow-y-auto"
        style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-2xl p-6 my-8" @click.outside="showModal = false">
            <div class="flex items-center justify-between mb-4 pb-3 border-b border-gray-100">
                <h3 class="text-base font-bold text-gray-900" x-text="isEdit ? 'Edit Service Package' : 'New Service Package'"></h3>
                <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form method="POST" :action="formAction" class="space-y-4">
                @csrf
                <template x-if="isEdit">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Package Name *</label>
                        <input type="text" name="name" x-model="pkg.name" required maxlength="120"
                            placeholder="e.g. 10,000km Minor Service Bundle"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Category *</label>
                        <input type="text" name="category" x-model="pkg.category" required maxlength="60"
                            placeholder="e.g. Periodic Service"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Description</label>
                        <input type="text" name="description" x-model="pkg.description" maxlength="255"
                            placeholder="Brief summary of included service scope..."
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Labour Line Description</label>
                        <input type="text" name="labour_description" x-model="pkg.labour_description" maxlength="150"
                            placeholder="e.g. Service Inspection & Oil Change Labour"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Labour Charge (RM)</label>
                        <input type="number" name="labour_charge" x-model="pkg.labour_charge" step="0.01" min="0"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm bg-white focus:ring-2 focus:ring-blue-500 focus:outline-none">
                    </div>
                </div>

                <div class="pt-3 border-t border-gray-100">
                    <div class="flex items-center justify-between mb-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700">Bundled Spare Parts</label>
                        <button type="button" @click="addRow()"
                            class="text-xs font-semibold text-blue-600 hover:text-blue-800 inline-flex items-center gap-1">
                            + Add Part Row
                        </button>
                    </div>

                    <div class="space-y-2 max-h-60 overflow-y-auto pr-1">
                        <template x-for="(row, idx) in pkg.items" :key="idx">
                            <div class="flex items-center gap-2">
                                <select :name="'items[' + idx + '][spare_part_id]'" x-model="row.spare_part_id"
                                    class="flex-1 border border-gray-300 rounded-lg px-3 py-2 text-xs bg-white">
                                    <option value="">-- Select Spare Part (optional) --</option>
                                    @foreach($spareParts as $sp)
                                    <option value="{{ $sp->id }}">
                                        {{ $sp->name }} [{{ $sp->part_number }}] (Stock: {{ $sp->stock }} — RM {{ number_format($sp->unit_price, 2) }})
                                    </option>
                                    @endforeach
                                </select>
                                <input type="number" :name="'items[' + idx + '][quantity]'" x-model="row.quantity" min="1"
                                    class="w-20 border border-gray-300 rounded-lg px-2.5 py-2 text-xs bg-white" placeholder="Qty">
                                <button type="button" @click="removeRow(idx)"
                                    class="px-2.5 py-2 rounded-lg border border-gray-200 text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                    Remove
                                </button>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-gray-100">
                    <button type="button" @click="showModal = false"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="bg-slate-900 text-white px-5 py-2 rounded-xl hover:bg-slate-800 text-xs font-bold shadow-sm transition"
                        x-text="isEdit ? 'Save Changes' : 'Create Package'">
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
