@extends('layouts.app')
@section('page-title', 'Inventory')

@section('content')

<div x-data="{
    showAdd: false,
    showEdit: false,
    showAdjust: false,
    showScanner: false,
    scanTarget: 'search',
    part: {},
    adjustPart: {},
    adjustType: 'add',
    openEdit(p) {
        this.part = p;
        this.showEdit = true;
    },
    openAdjust(p) {
        this.adjustPart = p;
        this.adjustType = 'add';
        this.showAdjust = true;
    },
    openScanner(target) {
        this.scanTarget = target;
        this.showScanner = true;
        this.$nextTick(() => startBarcodeScanner(target));
    },
    closeScanner() {
        this.showScanner = false;
        stopBarcodeScanner();
    }
}">

    <div class="flex justify-between items-center mb-6 flex-wrap gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">Spare Parts & Inventory</h2>
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-gray-100 text-gray-700 border border-gray-200">
                    {{ $totalParts }} cataloged items
                </span>
                @if($lowCount)
                <span class="text-xs font-semibold px-3 py-1 rounded-full bg-rose-50 text-rose-700 border border-rose-200 flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-rose-500 animate-pulse"></span>
                    {{ $lowCount }} low stock alerts
                </span>
                @endif
            </div>
            <p class="text-sm text-gray-500 mt-1">Monitor component stock levels, barcodes, and workshop replenishment</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('inventory.movements') }}"
                class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-blue-600" aria-hidden="true"></i> Stock Ledger
            </a>
            @if(auth()->user()->hasPermission('inventory.manage'))
                @if(auth()->user()->role === 'admin')
                <a href="/admin/purchase-orders"
                    class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-2">
                    <i data-lucide="shopping-cart" class="w-4 h-4 text-purple-600" aria-hidden="true"></i> Purchase Orders
                </a>
                @endif
                <button @click="showAdd = true"
                    class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-800 transition shadow-sm flex items-center gap-2">
                    <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i> Add New Part
                </button>
            @endif
        </div>
    </div>

    {{-- Inventory KPI Strip --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-5">
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Cataloged SKUs</p>
            <p class="text-2xl font-extrabold text-gray-900 mt-1">{{ number_format($totalParts) }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $categories->count() }} active categories</p>
        </div>
        <a href="{{ url()->current() }}?status=low" class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm hover:border-rose-300 transition block">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Low / Out Alerts</p>
            <p class="text-2xl font-extrabold {{ $lowCount > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-1">{{ number_format($lowCount) }}</p>
            <p class="text-xs text-gray-500 mt-1">{{ $outOfStockCount }} completely out of stock</p>
        </a>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Retail Stock Value</p>
            <p class="text-2xl font-extrabold text-gray-900 mt-1">RM {{ number_format($stockValue, 2) }}</p>
            <p class="text-xs text-gray-500 mt-1">Sell value of on-hand parts</p>
        </div>
        <div class="bg-white rounded-xl border border-gray-200/80 p-4 shadow-sm">
            <p class="text-xs font-semibold uppercase tracking-wider text-gray-500">Cost Valuation</p>
            <p class="text-2xl font-extrabold text-slate-800 mt-1">RM {{ number_format($costValue, 2) }}</p>
            <p class="text-xs text-emerald-700 font-medium mt-1">Est. margin: RM {{ number_format($stockValue - $costValue, 2) }}</p>
        </div>
    </div>

    {{-- Search + Filters + Barcode Scan --}}
    <form method="GET" id="inventory-search-form" class="mb-5 flex gap-2 flex-wrap items-center">
        <div class="relative flex-1 min-w-[220px] max-w-md">
            <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
            <input type="text" name="search" id="search-input" value="{{ $search }}"
                placeholder="Search by name, part number, or brand..."
                class="w-full pl-10 pr-4 py-2.5 border border-gray-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 shadow-sm">
        </div>
        <select name="category" onchange="this.form.submit()"
            class="border border-gray-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-gray-700 bg-white shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
            <option value="">All Categories</option>
            @foreach($categories as $catOption)
            <option value="{{ $catOption }}" {{ $category === $catOption ? 'selected' : '' }}>{{ $catOption }}</option>
            @endforeach
        </select>
        <select name="status" onchange="this.form.submit()"
            class="border border-gray-200 rounded-xl px-3.5 py-2.5 text-xs font-semibold text-gray-700 bg-white shadow-sm focus:outline-none focus:ring-2 focus:ring-blue-500/20">
            <option value="">All Stock Status</option>
            <option value="low" {{ $status === 'low' ? 'selected' : '' }}>Low Stock (&le; Min)</option>
            <option value="out" {{ $status === 'out' ? 'selected' : '' }}>Out of Stock (0)</option>
            <option value="ok" {{ $status === 'ok' ? 'selected' : '' }}>Healthy Stock</option>
            <option value="over" {{ $status === 'over' ? 'selected' : '' }}>Overstock</option>
        </select>
        <button type="submit" class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-xs font-semibold hover:bg-slate-800 transition shadow-sm">
            Search
        </button>
        <button type="button" @click="openScanner('search')"
            class="flex items-center gap-2 bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-xl text-xs font-semibold hover:bg-gray-50 shadow-sm transition"
            title="Scan barcode / QR code">
            <i data-lucide="scan-barcode" class="w-4 h-4 text-blue-600" aria-hidden="true"></i>
            <span>Scan Barcode</span>
        </button>
        @if($search || $category || $status)
        <a href="{{ url()->current() }}" class="px-3.5 py-2.5 rounded-xl text-xs font-semibold border border-gray-200 bg-white text-gray-600 hover:bg-gray-50">Clear</a>
        @endif
    </form>

    {{-- Parts Table --}}
    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left">
            <thead>
                <tr class="bg-gray-50/80 text-xs font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-100">
                    <th scope="col" class="px-5 py-3.5">Part Specification</th>
                    <th scope="col" class="px-5 py-3.5">Category</th>
                    <th scope="col" class="px-5 py-3.5">SKU / Part No.</th>
                    <th scope="col" class="px-5 py-3.5">Sell / Cost Price</th>
                    <th scope="col" class="px-5 py-3.5">Stock Level</th>
                    <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($parts as $part)
                @php
                    $low = $part->stock <= $part->min_stock;
                    $outOfStock = $part->stock <= 0;
                    $margin = $part->profit_margin;
                @endphp
                <tr class="hover:bg-gray-50/60 transition {{ $low ? 'bg-rose-50/30' : '' }}">
                    <td class="px-5 py-4">
                        <p class="font-bold text-sm text-gray-900">{{ $part->name }}</p>
                        @if($part->brand)
                        <p class="text-xs font-medium text-gray-500 mt-0.5">{{ $part->brand }}</p>
                        @endif
                    </td>
                    <td class="px-5 py-4">
                        <span class="text-xs font-semibold bg-gray-100 text-gray-700 px-2.5 py-1 rounded-md border border-gray-200">
                            {{ $part->category }}
                        </span>
                    </td>
                    <td class="px-5 py-4">
                        <span class="font-mono text-xs font-bold text-gray-800 bg-gray-50 px-2.5 py-1 rounded border border-gray-200">
                            {{ $part->part_number }}
                        </span>
                    </td>
                    <td class="px-5 py-4">
                        <p class="font-bold text-sm text-gray-900">RM {{ number_format($part->unit_price, 2) }}</p>
                        <div class="flex items-center gap-1.5 mt-0.5 text-xs text-gray-500">
                            <span>Cost: RM {{ number_format($part->cost_price ?? 0, 2) }}</span>
                            @if($margin !== null && (float) ($part->cost_price ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold text-[10px]">
                                {{ number_format($margin, 1) }}%
                            </span>
                            @endif
                        </div>
                    </td>
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-2">
                            <span class="font-bold text-sm {{ $low ? 'text-rose-600' : 'text-gray-900' }}">
                                {{ $part->stock }}
                            </span>
                            <span class="text-xs text-gray-400 font-medium">/ min {{ $part->min_stock }}</span>
                            @if($outOfStock)
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold uppercase bg-rose-100 text-rose-800 border border-rose-300 px-2 py-0.5 rounded">
                                Out of Stock
                            </span>
                            @elseif($low)
                            <span class="inline-flex items-center gap-1 text-[11px] font-bold uppercase bg-rose-50 text-rose-700 border border-rose-200 px-2 py-0.5 rounded">
                                Low Stock
                            </span>
                            @endif
                        </div>
                    </td>
                    <td class="px-5 py-4 text-right whitespace-nowrap">
                        <div class="flex items-center justify-end gap-1.5">
                            <a href="{{ route('inventory.movements', ['spare_part_id' => $part->id]) }}"
                                class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-2.5 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1"
                                title="View stock movement history">
                                <i data-lucide="history" class="w-3.5 h-3.5 text-blue-600" aria-hidden="true"></i>
                                <span>History</span>
                            </a>
                            @if(auth()->user()->hasPermission('inventory.manage'))
                            <button type="button"
                                @click="openAdjust({
                                    id:          {{ $part->id }},
                                    name:        '{{ addslashes($part->name) }}',
                                    part_number: '{{ addslashes($part->part_number) }}',
                                    stock:       {{ (int) $part->stock }}
                                })"
                                class="text-xs font-semibold bg-white border border-blue-200 text-blue-700 hover:bg-blue-50 px-2.5 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1">
                                <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-blue-600" aria-hidden="true"></i>
                                <span>Adjust</span>
                            </button>
                            <button type="button"
                                @click="openEdit({
                                    id:           {{ $part->id }},
                                    name:         '{{ addslashes($part->name) }}',
                                    brand:        '{{ addslashes($part->brand ?? '') }}',
                                    part_number:  '{{ addslashes($part->part_number) }}',
                                    category:     '{{ $part->category }}',
                                    unit_price:   '{{ $part->unit_price }}',
                                    cost_price:   '{{ $part->cost_price ?? 0 }}',
                                    stock:        '{{ $part->stock }}',
                                    min_stock:    '{{ $part->min_stock }}'
                                })"
                                class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                                <i data-lucide="pencil" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i>
                                <span>Edit</span>
                            </button>
                            <form method="POST" action="/inventory/spare-parts/{{ $part->id }}" class="inline"
                                onsubmit="return confirmSubmit(event, {title:'Delete part?', message:'This will permanently delete {{ addslashes($part->name) }} ({{ addslashes($part->part_number) }}) from inventory. This cannot be undone.', confirmLabel:'Delete Part'})">
                                @csrf @method('DELETE')
                                <button type="submit"
                                    class="text-xs font-semibold bg-white border border-gray-200 text-rose-600 hover:bg-rose-50 px-3 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 text-rose-500" aria-hidden="true"></i>
                                    <span>Delete</span>
                                </button>
                            </form>
                            @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="py-8 text-center text-gray-400">No parts found.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($parts->hasPages())
    <div class="px-4 py-3 border-t">
        {{ $parts->links() }}
    </div>
    @endif
    </div>

    @if(auth()->user()->hasPermission('inventory.manage'))
    {{-- Add Modal --}}
    <div x-show="showAdd" x-transition.opacity
        @keydown.escape.window="if (showAdd) showAdd = false"
        role="dialog" aria-modal="true"
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4" style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-lg p-6" @click.outside="showAdd = false">
            <div class="flex justify-between items-center mb-5 pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-800 flex items-center justify-center">
                        <i data-lucide="package-plus" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-gray-900">Add New Part</h3>
                </div>
                <button @click="showAdd = false" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>
            <form method="POST" action="/inventory/spare-parts" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @csrf
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Part Name *</label>
                    <input type="text" name="name" value="{{ old('name') }}"
                        placeholder="e.g. Engine Oil 5W-30"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Brand</label>
                    <input type="text" name="brand" value="{{ old('brand') }}"
                        placeholder="e.g. Castrol"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Part Number *</label>
                    <div class="flex gap-2">
                        <input type="text" name="part_number" id="add-part-number" value="{{ old('part_number') }}"
                            placeholder="e.g. CO-5W30-4L"
                            class="flex-1 border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white font-mono"
                            required>
                        <button type="button" @click="openScanner('add-part')" title="Scan barcode for part number"
                            class="border border-gray-300 text-slate-700 px-3 rounded-lg hover:bg-gray-100 transition flex items-center justify-center">
                            <i data-lucide="scan-barcode" class="w-4 h-4" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Category *</label>
                    <select name="category"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                        <option value="">Select</option>
                        @foreach(['Lubricants','Filters','Brakes','Engine','Electrical','Cooling','Transmission','Suspension','Steering','Tyres','Accessories'] as $cat)
                        <option value="{{ $cat }}" {{ old('category') === $cat ? 'selected' : '' }}>{{ $cat }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Sell Price (RM) *</label>
                    <input type="number" name="unit_price" value="{{ old('unit_price') }}"
                        step="0.01" min="0" placeholder="0.00"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Cost Price (RM)</label>
                    <input type="number" name="cost_price" value="{{ old('cost_price', '0.00') }}"
                        step="0.01" min="0" placeholder="0.00"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Initial Stock *</label>
                    <input type="number" name="stock" value="{{ old('stock', 0) }}" min="0"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Min Stock *</label>
                    <input type="number" name="min_stock" value="{{ old('min_stock', 5) }}" min="1"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div class="md:col-span-2 flex items-center justify-end gap-2.5 pt-3 border-t border-gray-100">
                    <button type="button" @click="showAdd = false"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="bg-slate-900 text-white px-5 py-2 rounded-xl hover:bg-slate-800 text-xs font-bold shadow-sm transition">
                        Add Part
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Edit Modal --}}
    <div x-show="showEdit"
        @keydown.escape.window="if (showEdit) showEdit = false"
        role="dialog" aria-modal="true"
        x-transition.opacity
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-lg p-6" @click.outside="showEdit = false">
            <div class="flex justify-between items-center mb-5 pb-3 border-b border-gray-100">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-800 flex items-center justify-center">
                        <i data-lucide="edit-3" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <h3 class="text-base font-bold text-gray-900">Edit Part</h3>
                </div>
                <button @click="showEdit = false" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <form method="POST" :action="'/inventory/spare-parts/' + part.id">
                @csrf @method('PUT')
                <div class="grid grid-cols-2 gap-4">
                    <div class="col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Part Name *</label>
                        <input type="text" name="name" :value="part.name"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                            required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Brand</label>
                        <input type="text" name="brand" :value="part.brand"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Part Number *</label>
                        <input type="text" name="part_number" :value="part.part_number"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white font-mono"
                            required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Category *</label>
                        <select name="category"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                            required>
                            @foreach(['Lubricants','Filters','Brakes','Engine','Electrical','Cooling','Transmission','Suspension','Steering','Tyres','Accessories'] as $cat)
                            <option value="{{ $cat }}" :selected="part.category === '{{ $cat }}'">{{ $cat }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Sell Price (RM) *</label>
                        <input type="number" name="unit_price" :value="part.unit_price"
                            step="0.01" min="0"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                            required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Cost Price (RM)</label>
                        <input type="number" name="cost_price" :value="part.cost_price"
                            step="0.01" min="0"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Stock *</label>
                        <input type="number" name="stock" :value="part.stock" min="0"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                            required>
                    </div>
                    <div>
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Min Stock *</label>
                        <input type="number" name="min_stock" :value="part.min_stock" min="1"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                            required>
                    </div>
                    <div class="col-span-2">
                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Stock Change Note (Optional)</label>
                        <input type="text" name="adjustment_reason"
                            placeholder="Reason if stock quantity changed (logged to Stock Ledger)"
                            class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white">
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2.5 mt-5 pt-3 border-t border-gray-100">
                    <button type="button" @click="showEdit = false"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="bg-slate-900 text-white px-5 py-2 rounded-xl hover:bg-slate-800 text-xs font-bold shadow-sm transition">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Quick Stock Adjustment Modal --}}
    <div x-show="showAdjust"
        @keydown.escape.window="if (showAdjust) showAdjust = false"
        role="dialog" aria-modal="true"
        x-transition.opacity
        class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm z-50 flex items-center justify-center p-4"
        style="display:none">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-md p-6" @click.outside="showAdjust = false">
            <div class="flex justify-between items-center mb-4 pb-3 border-b border-gray-100">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Quick Stock Adjustment</h3>
                    <p class="text-xs text-gray-500 mt-0.5" x-text="adjustPart.name + ' (' + adjustPart.part_number + ')'"></p>
                </div>
                <button @click="showAdjust = false" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>

            <div class="mb-4 px-3.5 py-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between">
                <span class="text-xs font-semibold text-slate-600">Current On-Hand Stock</span>
                <span class="text-sm font-extrabold text-slate-900" x-text="adjustPart.stock + ' units'"></span>
            </div>

            <form method="POST" :action="'/inventory/spare-parts/' + adjustPart.id + '/adjust'" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Adjustment Type *</label>
                    <select name="action_type" x-model="adjustType"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white" required>
                        <option value="add">Restock / Add Units (+)</option>
                        <option value="deduct">Deduct / Write-off Units (-)</option>
                        <option value="set">Physical Stocktake (Set Exact Count)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5"
                        x-text="adjustType === 'set' ? 'New Physical Count *' : 'Quantity *'"></label>
                    <input type="number" name="quantity" :min="adjustType === 'set' ? 0 : 1" value="1"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Reason / Reference *</label>
                    <input type="text" name="reason"
                        placeholder="e.g. Monthly stocktake, damaged seal, cash purchase"
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white"
                        required>
                </div>
                <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-gray-100">
                    <button type="button" @click="showAdjust = false"
                        class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 transition">
                        Cancel
                    </button>
                    <button type="submit"
                        class="bg-slate-900 text-white px-5 py-2 rounded-xl hover:bg-slate-800 text-xs font-bold shadow-sm transition">
                        Confirm Adjustment
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Barcode / QR Scanner Modal — available to everyone, not just
         inventory.manage holders, since the "Scan" button next to the
         search bar (usable by anyone) opens it too. --}}
    <div x-show="showScanner" x-transition.opacity
        role="dialog" aria-modal="true"
        class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm z-[60] flex items-center justify-center p-4"
        style="display:none"
        @keydown.escape.window="closeScanner()">
        <div class="bg-white rounded-2xl shadow-xl border border-gray-200 w-full max-w-sm overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b">
                <div>
                    <h3 class="text-base font-semibold text-gray-800 flex items-center gap-2">
                        <i data-lucide="scan-barcode" class="w-5 h-5 text-blue-600" aria-hidden="true"></i>
                        Barcode / QR Scanner
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">Point your camera at a barcode or QR code</p>
                </div>
                <button @click="closeScanner()" class="text-gray-400 hover:text-gray-600">
                    <i data-lucide="x" class="w-5 h-5" aria-hidden="true"></i>
                </button>
            </div>
            <div id="barcode-scanner-container" class="w-full bg-black" style="height: 280px;"></div>
            <div class="px-5 py-3 bg-gray-50 border-t space-y-2">
                <p class="text-xs text-gray-500 text-center" id="scanner-status">Initialising camera…</p>
                <div class="flex gap-2 pt-1 border-t">
                    <input type="text" id="inventory-laser-input"
                        placeholder="Or scan with USB laser scanner..."
                        class="flex-1 border border-gray-300 rounded-lg px-3 py-1.5 text-xs font-mono focus:outline-none focus:ring-2 focus:ring-blue-500 bg-white"
                        onkeydown="if(event.key==='Enter'){ event.preventDefault(); handleScanResult(this.value.trim(), window._currentScanTarget || 'search'); }">
                    <button type="button" onclick="handleScanResult(document.getElementById('inventory-laser-input').value.trim(), window._currentScanTarget || 'search')"
                        class="bg-slate-900 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold hover:bg-slate-800 transition">
                        Select
                    </button>
                </div>
            </div>
        </div>
    </div>

</div>

{{-- html5-qrcode bundled via @vite('resources/js/scanner.js') below --}}
<script>
let _qrScanner = null;
window._currentScanTarget = 'search';

function playInventoryBeep() {
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.type = 'sine';
        osc.frequency.setValueAtTime(880, ctx.currentTime);
        gain.gain.setValueAtTime(0.1, ctx.currentTime);
        osc.connect(gain);
        gain.connect(ctx.destination);
        osc.start();
        osc.stop(ctx.currentTime + 0.12);
    } catch(e) {}
}

function startBarcodeScanner(target) {
    window._currentScanTarget = target;
    const container = document.getElementById('barcode-scanner-container');
    const status    = document.getElementById('scanner-status');
    const laserInput = document.getElementById('inventory-laser-input');
    if (laserInput) {
        laserInput.value = '';
        setTimeout(() => laserInput.focus(), 250);
    }

    if (_qrScanner) {
        try { _qrScanner.clear(); } catch(e) {}
        _qrScanner = null;
    }

    container.innerHTML = '';

    if (typeof Html5Qrcode === 'undefined') {
        status.textContent = 'Scanner library loading. You can use handheld input below.';
        return;
    }

    _qrScanner = new Html5Qrcode('barcode-scanner-container');

    Html5Qrcode.getCameras().then(cameras => {
        if (!cameras || cameras.length === 0) {
            status.textContent = 'No camera found. You can use handheld input below.';
            return;
        }

        const cameraId = cameras[cameras.length - 1].id; // prefer rear camera
        status.textContent = 'Camera ready — scan your barcode or QR code.';

        _qrScanner.start(
            cameraId,
            { fps: 10, qrbox: { width: 240, height: 160 } },
            (decodedText) => {
                handleScanResult(decodedText.trim(), target);
            },
            () => {} // ignore parse errors
        ).catch(err => {
            status.textContent = 'Camera unavailable. Use handheld scanner below.';
        });
    }).catch(err => {
        status.textContent = 'Camera permission denied or unavailable. Use handheld scanner below.';
    });
}

function stopBarcodeScanner() {
    if (_qrScanner) {
        _qrScanner.stop().catch(() => {}).finally(() => {
            _qrScanner = null;
        });
    }
}

function handleScanResult(value, target) {
    if (!value) return;
    playInventoryBeep();
    stopBarcodeScanner();

    // Close modal via Alpine
    const wrapper = document.querySelector('[x-data]');
    if (wrapper && wrapper.__x) {
        wrapper.__x.$data.showScanner = false;
    } else {
        // Fallback for Alpine v3
        const el = document.querySelector('[x-data]');
        if (el && el._x_dataStack) el._x_dataStack[0].showScanner = false;
    }

    if (target === 'search') {
        // Fill search box and auto-submit
        const input = document.getElementById('search-input');
        if (input) {
            input.value = value;
            document.getElementById('inventory-search-form').submit();
        }
    } else if (target === 'add-part') {
        // Fill the part number field in the Add modal
        const pn = document.getElementById('add-part-number');
        if (pn) pn.value = value;
    }
}
</script>

@push('scripts')
@vite('resources/js/scanner.js')
@endpush

@endsection