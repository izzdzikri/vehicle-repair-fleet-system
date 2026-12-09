@extends('layouts.app')
@section('page-title', 'Add Vehicle')

@section('content')
<div class="max-w-xl mx-auto">

    @php
        $base = auth()->user()->role === 'admin' ? '/admin' :
               (auth()->user()->role === 'corporate' ? '/client' : '/customer');
    @endphp
    <a href="{{ $base }}/vehicles"
        class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm mb-4 transition">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Vehicles
    </a>

    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-7">
        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 flex items-center justify-center">
                <i data-lucide="car" class="w-5 h-5" aria-hidden="true"></i>
            </div>
            <div>
                <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">Register New Vehicle</h2>
                <p class="text-xs font-medium text-gray-500 mt-0.5">Add vehicle information to workshop fleet inventory</p>
            </div>
        </div>

        <form method="POST" action="{{ $base }}/vehicles" class="space-y-4">
            @csrf

            {{-- Admin can assign to any customer (Corporate Fleet vs Individual) --}}
            @if(auth()->user()->role === 'admin' && isset($owners) && $owners)
            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                <label for="vehicle-user-id" class="block text-xs font-bold uppercase tracking-wider text-gray-800 mb-1">
                    Assign Vehicle Ownership <span class="text-rose-500">*</span>
                </label>
                <p id="vehicle-user-id-help" class="text-xs text-gray-500 mb-2.5">
                    Categorize this vehicle under a <strong>Corporate Fleet</strong> or an <strong>Individual Customer</strong>:
                </p>
                <select id="vehicle-user-id" name="user_id"
                    aria-describedby="vehicle-user-id-help @error('user_id') vehicle-user-id-error @enderror"
                    @error('user_id') aria-invalid="true" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 bg-white" required>
                    <option value="">Choose registered owner / company...</option>

                    @php
                        $corporateOwners = $owners->filter(fn($u) => $u->role === 'corporate');
                        $individualOwners = $owners->filter(fn($u) => $u->role === 'individual');
                    @endphp

                    @if($corporateOwners->count())
                    <optgroup label="Corporate Fleets (Company Accounts)">
                        @foreach($corporateOwners as $o)
                        <option value="{{ $o->id }}" {{ old('user_id') == $o->id ? 'selected' : '' }}>
                            {{ $o->company->name ?? 'Company Account' }} — PIC: {{ $o->name }} ({{ $o->email }})
                        </option>
                        @endforeach
                    </optgroup>
                    @endif

                    @if($individualOwners->count())
                    <optgroup label="Individual Private Owners">
                        @foreach($individualOwners as $o)
                        <option value="{{ $o->id }}" {{ old('user_id') == $o->id ? 'selected' : '' }}>
                            {{ $o->name }} — {{ $o->contact_no ?? $o->email }}
                        </option>
                        @endforeach
                    </optgroup>
                    @endif
                </select>
                @error('user_id')
                <p id="vehicle-user-id-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>
            @endif

            <div>
                <label for="vehicle-plate-number" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Plate Number *</label>
                <input id="vehicle-plate-number" type="text" name="plate_number" value="{{ old('plate_number') }}"
                    @error('plate_number') aria-invalid="true" aria-describedby="vehicle-plate-number-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm font-mono font-bold uppercase focus:ring-2 focus:ring-blue-500"
                    placeholder="e.g. WXY 1234" required>
                @error('plate_number')
                <p id="vehicle-plate-number-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="vehicle-brand" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Brand / Make *</label>
                    <input id="vehicle-brand" type="text" name="brand" value="{{ old('brand') }}"
                        @error('brand') aria-invalid="true" aria-describedby="vehicle-brand-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500"
                        placeholder="e.g. Toyota, Proton, Honda" required>
                    @error('brand')
                    <p id="vehicle-brand-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="vehicle-model" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Model *</label>
                    <input id="vehicle-model" type="text" name="model" value="{{ old('model') }}"
                        @error('model') aria-invalid="true" aria-describedby="vehicle-model-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500"
                        placeholder="e.g. Hilux, Saga, City" required>
                    @error('model')
                    <p id="vehicle-model-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="vehicle-year" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Year of Manufacture *</label>
                    <input id="vehicle-year" type="number" name="year" min="1980" max="{{ date('Y') + 1 }}"
                        value="{{ old('year', date('Y')) }}"
                        @error('year') aria-invalid="true" aria-describedby="vehicle-year-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500"
                        required>
                    @error('year')
                    <p id="vehicle-year-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="vehicle-mileage" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Current Mileage (km)</label>
                    <input id="vehicle-mileage" type="number" name="mileage" step="0.01" value="{{ old('mileage', 0) }}"
                        @error('mileage') aria-invalid="true" aria-describedby="vehicle-mileage-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500">
                    @error('mileage')
                    <p id="vehicle-mileage-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="pt-3">
                <button type="submit"
                    class="w-full bg-slate-900 text-white py-2.5 rounded-xl hover:bg-slate-800 text-sm font-bold shadow-sm transition flex items-center justify-center gap-2">
                    <i data-lucide="plus-circle" class="w-4 h-4" aria-hidden="true"></i> Save Vehicle Record
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
