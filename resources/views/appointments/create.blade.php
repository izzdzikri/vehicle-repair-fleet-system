@extends('layouts.app')
@section('page-title', 'Book Appointment')

@section('content')

<div class="max-w-xl mx-auto">
    @php
        $backUrl = request()->segment(1) === 'customer' ? '/customer/dashboard' : '/client/dashboard';
    @endphp
    <a href="{{ $backUrl }}"
        class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-lg shadow-sm mb-4 transition">
        <i data-lucide="arrow-left" class="w-3.5 h-3.5" aria-hidden="true"></i> Back to Dashboard
    </a>

    <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-7">
        <div class="flex items-center gap-3 mb-6 pb-4 border-b border-gray-100">
            <div class="w-10 h-10 rounded-xl bg-slate-100 text-slate-800 flex items-center justify-center">
                <i data-lucide="calendar-plus" class="w-5 h-5" aria-hidden="true"></i>
            </div>
            <div>
                <h2 class="text-xl font-extrabold text-gray-900 tracking-tight">Book Service Appointment</h2>
                <p class="text-xs font-medium text-gray-500 mt-0.5">Schedule a slot for vehicle maintenance or repair</p>
            </div>
        </div>

        <form method="POST" action="{{ request()->segment(1) === 'customer' ? '/customer/appointments' : '/client/appointments' }}" class="space-y-4">
            @csrf

            <div>
                <label for="appointment-vehicle-id" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Select Vehicle *</label>
                <select id="appointment-vehicle-id" name="vehicle_id"
                    @error('vehicle_id') aria-invalid="true" aria-describedby="appointment-vehicle-id-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white" required>
                    <option value="">Choose vehicle...</option>
                    @foreach($vehicles as $v)
                        <option value="{{ $v->id }}" {{ (string)old('vehicle_id', request('vehicle_id')) === (string)$v->id ? 'selected' : '' }}>
                            {{ $v->plate_number }} — {{ $v->brand }} {{ $v->model }} ({{ $v->year }})
                        </option>
                    @endforeach
                </select>
                @error('vehicle_id')
                <p id="appointment-vehicle-id-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="appointment-service-type" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Service Type *</label>
                @php
                    $reqType = old('service_type', request('service_type', ''));
                    $commonTypes = ['Oil Change', 'Tyre Replacement', 'Brake Service', 'Engine Diagnostics', 'Full Service', 'Air Conditioning', 'Battery Replacement', 'Other'];
                @endphp
                <select id="appointment-service-type" name="service_type"
                    @error('service_type') aria-invalid="true" aria-describedby="appointment-service-type-error" @enderror
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none bg-white" required>
                    <option value="">Select service required...</option>
                    @if($reqType && !in_array($reqType, $commonTypes))
                        <option value="{{ $reqType }}" selected>{{ $reqType }} (From Maintenance Alert)</option>
                    @endif
                    @foreach($commonTypes as $type)
                        <option value="{{ $type }}" {{ $reqType === $type ? 'selected' : '' }}>{{ $type }}</option>
                    @endforeach
                </select>
                @error('service_type')
                <p id="appointment-service-type-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="appointment-date" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Preferred Date *</label>
                    <input id="appointment-date" type="date" name="date" min="{{ date('Y-m-d') }}"
                        value="{{ old('date', request('date', '')) }}"
                        @error('date') aria-invalid="true" aria-describedby="appointment-date-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none" required>
                    @error('date')
                    <p id="appointment-date-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="appointment-time" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Preferred Time *</label>
                    <input id="appointment-time" type="time" name="time"
                        value="{{ old('time', request('time', '09:00')) }}"
                        @error('time') aria-invalid="true" aria-describedby="appointment-time-error" @enderror
                        class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none" required>
                    @error('time')
                    <p id="appointment-time-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="appointment-notes" class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Additional Notes / Symptoms (Optional)</label>
                <textarea id="appointment-notes" name="notes" rows="3"
                    @error('notes') aria-invalid="true" aria-describedby="appointment-notes-error" @enderror
                    placeholder="Describe any warning lights, abnormal noises, or specific instructions..."
                    class="w-full border border-gray-300 rounded-lg px-3.5 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:outline-none">{{ old('notes', request('notes', '')) }}</textarea>
                @error('notes')
                <p id="appointment-notes-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <div class="pt-2">
                <button type="submit"
                    class="w-full bg-slate-900 text-white py-2.5 rounded-xl hover:bg-slate-800 text-sm font-bold shadow-sm transition flex items-center justify-center gap-2">
                    <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Submit Appointment Booking
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
