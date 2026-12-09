@extends('layouts.app')
@section('page-title', 'Appointments')

@section('content')

<div class="flex justify-between items-center mb-6 flex-wrap gap-4">
    <div>
        <div class="flex items-center gap-3">
            <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">Appointments</h2>
            <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-gray-100 text-gray-600 border border-gray-200">
                {{ $statusCounts['all'] }} total bookings
            </span>
        </div>
        <p class="text-sm text-gray-500 mt-1">Manage scheduled service appointments and customer walk-ins</p>
    </div>
    @php
        $isWorkshopView = in_array(auth()->user()->role, ['admin', 'coordinator'], true);
        $rolePrefix = auth()->user()->role === 'coordinator' ? 'coordinator' : 'admin';
        $toggleHref = function (string $mode) use ($search) {
            $params = array_filter([
                'view' => $mode,
                'status' => request('status'),
                'search' => $search !== '' ? $search : null,
            ]);
            return url()->current() . '?' . http_build_query($params);
        };
    @endphp
    <div class="flex items-center gap-2 flex-wrap">
        @if($isWorkshopView)
        <a href="/{{ $rolePrefix }}/appointments/queue"
            class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2.5 rounded-xl text-sm font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-2">
            <i data-lucide="clock" class="w-4 h-4 text-blue-600" aria-hidden="true"></i> Today's Queue
        </a>
        <div class="inline-flex rounded-xl border border-gray-200 bg-white p-1 shadow-sm" role="group" aria-label="View mode">
            <a href="{{ $toggleHref('tree') }}"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5 {{ $viewMode === 'tree' ? 'bg-slate-900 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                <i data-lucide="git-fork" class="w-3.5 h-3.5" aria-hidden="true"></i> Tree View
            </a>
            <a href="{{ $toggleHref('table') }}"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition inline-flex items-center gap-1.5 {{ $viewMode === 'table' ? 'bg-slate-900 text-white shadow-sm' : 'text-gray-600 hover:text-gray-900' }}">
                <i data-lucide="table" class="w-3.5 h-3.5" aria-hidden="true"></i> Table View
            </a>
        </div>
        @endif
        @if(auth()->user()->role === 'admin')
        <a href="/admin/appointments/walkin"
            class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-800 transition shadow-sm flex items-center gap-2">
            <i data-lucide="user-plus" class="w-4 h-4" aria-hidden="true"></i> New Walk-in
        </a>
        @elseif(auth()->user()->role === 'coordinator')
        <a href="/coordinator/appointments/walkin"
            class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-800 transition shadow-sm flex items-center gap-2">
            <i data-lucide="user-plus" class="w-4 h-4" aria-hidden="true"></i> New Walk-in
        </a>
        @elseif(auth()->user()->role === 'staff')
        <a href="/staff/appointments/walkin"
            class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-800 transition shadow-sm flex items-center gap-2">
            <i data-lucide="user-plus" class="w-4 h-4" aria-hidden="true"></i> New Walk-in
        </a>
        @else
        <a href="{{ request()->segment(1) === 'customer' ? '/customer/appointments/create' : '/client/appointments/create' }}"
            class="bg-slate-900 text-white px-4 py-2.5 rounded-xl text-sm font-semibold hover:bg-slate-800 transition shadow-sm flex items-center gap-2">
            <i data-lucide="calendar-plus" class="w-4 h-4" aria-hidden="true"></i> Book Appointment
        </a>
        @endif
    </div>
</div>

@if(auth()->user()->role === 'admin')
<div class="bg-white rounded-xl border border-gray-200/80 shadow-sm p-4 mb-6 flex items-center justify-between flex-wrap gap-4">
    <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-lg bg-blue-50 border border-blue-100 flex items-center justify-center text-blue-600 shrink-0">
            <i data-lucide="gauge" class="w-5 h-5" aria-hidden="true"></i>
        </div>
        <div>
            <div class="text-sm font-bold text-gray-900">Daily Booking Capacity</div>
            <p class="text-xs text-gray-500">Maximum concurrent appointments allowed per working day: <span class="font-bold text-blue-600">{{ $capacity }} slots</span></p>
        </div>
    </div>
    <form method="POST" action="/admin/appointments/capacity" class="flex items-center gap-2">
        @csrf
        <label for="capacity-input" class="text-xs font-semibold text-gray-600">Max/Day:</label>
        <input id="capacity-input" type="number" name="daily_appointment_capacity" value="{{ $capacity }}" min="1" max="200"
            class="w-24 border border-gray-200 rounded-lg px-3 py-1.5 text-sm font-semibold focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
        <button type="submit" class="bg-slate-900 text-white px-3.5 py-1.5 rounded-lg text-xs font-semibold hover:bg-slate-800 transition shadow-sm">
            Save
        </button>
    </form>
</div>
@endif

{{-- Search & Filters --}}
<div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-5">
    {{-- Search --}}
    <form method="GET" class="flex gap-2 max-w-md w-full">
        @if($isWorkshopView)<input type="hidden" name="view" value="{{ $viewMode }}">@endif
        @if(request('status'))<input type="hidden" name="status" value="{{ request('status') }}">@endif
        <div class="relative flex-1">
            <i data-lucide="search" class="w-4 h-4 text-gray-400 absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
            <input type="text" name="search" value="{{ $search }}"
                placeholder="Search plate, customer, or service..."
                class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl text-sm bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 shadow-sm">
        </div>
        <button type="submit" class="bg-slate-900 text-white px-4 py-2 rounded-xl text-xs font-semibold hover:bg-slate-800 transition shadow-sm">
            Search
        </button>
        @if($search)
        @php
            $clearParams = array_filter([
                'view' => $isWorkshopView ? $viewMode : null,
                'status' => request('status'),
            ]);
        @endphp
        <a href="{{ url()->current() }}{{ count($clearParams) ? '?' . http_build_query($clearParams) : '' }}"
            class="px-3.5 py-2 rounded-xl text-xs font-semibold border border-gray-200 bg-white text-gray-600 hover:bg-gray-50 flex items-center">
            Clear
        </a>
        @endif
    </form>

    {{-- Filter tabs — accessible to all roles --}}
    @php
        $baseRoute = match(auth()->user()->role) {
            'coordinator' => '/coordinator/appointments',
            'corporate'   => '/client/appointments',
            'individual'  => '/customer/appointments',
            default       => '/admin/appointments',
        };
        $searchQs = $search ? 'search=' . urlencode($search) : '';
        $viewQs   = $isWorkshopView ? 'view=' . urlencode($viewMode) : '';
        $tabHref  = function ($status = null) use ($baseRoute, $searchQs, $viewQs) {
            $params = array_filter([$viewQs, $status ? "status={$status}" : null, $searchQs]);
            return $baseRoute . (count($params) ? '?' . implode('&', $params) : '');
        };
    @endphp
    <div class="flex items-center gap-1.5 overflow-x-auto pb-1">
        <a href="{{ $tabHref() }}"
            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition border {{ !request('status') ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            All <span class="ml-1 opacity-75 font-normal">({{ $statusCounts['all'] }})</span>
        </a>
        <a href="{{ $tabHref('pending') }}"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition border {{ request('status') === 'pending' ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
            Pending <span class="ml-0.5 opacity-75 font-normal">({{ $statusCounts['pending'] }})</span>
        </a>
        <a href="{{ $tabHref('confirmed') }}"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition border {{ request('status') === 'confirmed' ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            <span class="w-2 h-2 rounded-full bg-blue-400"></span>
            Confirmed <span class="ml-0.5 opacity-75 font-normal">({{ $statusCounts['confirmed'] }})</span>
        </a>
        <a href="{{ $tabHref('completed') }}"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition border {{ request('status') === 'completed' ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
            Completed <span class="ml-0.5 opacity-75 font-normal">({{ $statusCounts['completed'] }})</span>
        </a>
        <a href="{{ $tabHref('cancelled') }}"
            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold transition border {{ request('status') === 'cancelled' ? 'bg-slate-900 text-white border-slate-900 shadow-sm' : 'bg-white text-gray-600 border-gray-200 hover:bg-gray-50' }}">
            <span class="w-2 h-2 rounded-full bg-rose-400"></span>
            Cancelled <span class="ml-0.5 opacity-75 font-normal">({{ $statusCounts['cancelled'] }})</span>
        </a>
    </div>
</div>

@if($viewMode === 'tree')
    {{-- Date & Lifecycle Tree View --}}
    <div x-data class="space-y-4">
        <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm px-4 py-3 flex items-center justify-between flex-wrap gap-3">
            <div class="flex items-center gap-2 text-xs text-gray-600 flex-wrap">
                <span class="font-bold text-gray-800 uppercase tracking-wider text-[11px] flex items-center gap-1.5">
                    <i data-lucide="git-fork" class="w-3.5 h-3.5 text-blue-600" aria-hidden="true"></i>
                    Lifecycle Hierarchy:
                </span>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">Date &amp; Slots</span>
                <span class="text-gray-400">&rarr;</span>
                <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-semibold">Appointment</span>
                <span class="text-gray-400">&rarr;</span>
                <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 font-semibold">Job Card</span>
                <span class="text-gray-400">&rarr;</span>
                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-semibold">Invoice</span>
            </div>
            <div class="flex items-center gap-2">
                <button type="button" @click="$dispatch('appointments-tree-expand')"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 transition inline-flex items-center gap-1.5">
                    <i data-lucide="chevrons-down" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i> Expand All
                </button>
                <button type="button" @click="$dispatch('appointments-tree-collapse')"
                    class="px-3 py-1.5 rounded-lg text-xs font-semibold border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 transition inline-flex items-center gap-1.5">
                    <i data-lucide="chevrons-up" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i> Collapse All
                </button>
            </div>
        </div>

        @forelse($dateTree as $section)
        <div x-data="{ openSection: {{ $section['default_open'] ? 'true' : 'false' }} }"
            @appointments-tree-expand.window="openSection = true"
            @appointments-tree-collapse.window="openSection = false"
            class="space-y-3">
            <button type="button" @click="openSection = !openSection" :aria-expanded="openSection.toString()"
                class="w-full flex items-center justify-between px-4 py-2.5 rounded-xl bg-slate-100/90 hover:bg-slate-200/70 border border-slate-200 text-left transition">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="chevron-right" class="w-4 h-4 text-slate-600 transition-transform" :class="openSection ? 'rotate-90' : ''" aria-hidden="true"></i>
                    <span class="text-xs font-extrabold uppercase tracking-wider text-slate-800">{{ $section['label'] }}</span>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-white text-slate-700 border border-slate-200">
                        {{ $section['total_count'] }} {{ $section['total_count'] === 1 ? 'appointment' : 'appointments' }}
                    </span>
                </div>
                <span class="text-[11px] font-medium text-slate-500" x-text="openSection ? 'Hide section' : 'Show section'"></span>
            </button>

            <div x-show="openSection" x-transition.opacity class="space-y-3">
                @foreach($section['days'] as $day)
                @php
                    $barColor = $day['utilization_pct'] >= 95
                        ? 'bg-rose-500'
                        : ($day['utilization_pct'] >= 70 ? 'bg-amber-500' : 'bg-emerald-500');
                @endphp
                <div x-data="{ openDay: {{ $section['default_open'] ? 'true' : 'false' }} }"
                    @appointments-tree-expand.window="openDay = true"
                    @appointments-tree-collapse.window="openDay = false"
                    class="bg-white rounded-xl border border-gray-200/90 shadow-sm overflow-visible">
                    <button type="button" @click="openDay = !openDay" :aria-expanded="openDay.toString()"
                        class="w-full px-5 py-3.5 flex items-center justify-between flex-wrap gap-3 hover:bg-gray-50/70 transition text-left rounded-t-xl">
                        <div class="flex items-center gap-3 flex-wrap">
                            <i data-lucide="chevron-right" class="w-4 h-4 text-gray-500 transition-transform shrink-0" :class="openDay ? 'rotate-90' : ''" aria-hidden="true"></i>
                            <div class="w-8 h-8 rounded-lg bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
                                <i data-lucide="calendar" class="w-4 h-4" aria-hidden="true"></i>
                            </div>
                            <span class="text-sm font-extrabold text-gray-900">{{ $day['label'] }}</span>
                            @if($day['relative'])
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full {{ $day['relative'] === 'Today' ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-700 border border-slate-200' }}">
                                {{ $day['relative'] }}
                            </span>
                            @endif
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @if($day['status_counts']['pending'] > 0)
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200">{{ $day['status_counts']['pending'] }} pending</span>
                                @endif
                                @if($day['status_counts']['confirmed'] > 0)
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">{{ $day['status_counts']['confirmed'] }} confirmed</span>
                                @endif
                                @if($day['status_counts']['completed'] > 0)
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">{{ $day['status_counts']['completed'] }} completed</span>
                                @endif
                                @if($day['status_counts']['cancelled'] > 0)
                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200">{{ $day['status_counts']['cancelled'] }} cancelled</span>
                                @endif
                            </div>
                        </div>

                        <div class="flex items-center gap-3">
                            <div class="text-right">
                                <span class="text-xs font-bold text-gray-800">{{ $day['booked_slots'] }} / {{ $day['capacity'] }} slots</span>
                                <span class="text-[11px] text-gray-400 ml-1">({{ $day['utilization_pct'] }}%)</span>
                            </div>
                            <div class="w-24 h-2 rounded-full bg-gray-100 overflow-hidden border border-gray-200/70">
                                <div class="h-full {{ $barColor }}" style="width: {{ $day['utilization_pct'] }}%"></div>
                            </div>
                        </div>
                    </button>

                    {{-- Vertical Tree Rail for Date Branch --}}
                    <div x-show="openDay" x-transition.opacity class="border-t border-gray-100 px-4 sm:px-5 py-3">
                        <div class="border-l-2 border-slate-200 ml-2 sm:ml-4 pl-4 space-y-3 py-1">
                            @foreach($day['appointments'] as $apt)
                            @php
                                $job = $apt->jobCard;
                                $inv = $job?->invoice;
                                $aptNote = $apt->notes;
                                if ($aptNote && str_contains($aptNote, 'Customer Complaint & Symptoms:')) {
                                    $aptNote = \Illuminate\Support\Str::after($aptNote, 'Customer Complaint & Symptoms:');
                                    $aptNote = trim(explode('•', explode("\n", $aptNote)[0])[0]);
                                }
                            @endphp
                            <div x-data="{ openLifecycle: {{ $job ? 'true' : 'false' }} }"
                                @appointments-tree-expand.window="openLifecycle = true"
                                @appointments-tree-collapse.window="openLifecycle = false"
                                class="relative bg-slate-50/60 hover:bg-white rounded-xl border border-gray-200/90 p-4 transition">
                                {{-- Horizontal branch tick --}}
                                <span class="hidden sm:block absolute -left-4 top-6 w-4 border-t-2 border-slate-200" aria-hidden="true"></span>

                                {{-- Appointment Node Header --}}
                                <div class="flex items-start justify-between gap-3 flex-wrap">
                                    <div class="flex items-start gap-2.5 flex-wrap flex-1 min-w-0">
                                        <button type="button" @click="openLifecycle = !openLifecycle" :aria-expanded="openLifecycle.toString()"
                                            class="mt-0.5 p-1 rounded-md border border-gray-200 bg-white text-gray-600 hover:bg-gray-100 transition shrink-0"
                                            title="Toggle lifecycle children (Job Card & Invoice)">
                                            <i data-lucide="chevron-right" class="w-3.5 h-3.5 transition-transform" :class="openLifecycle ? 'rotate-90' : ''" aria-hidden="true"></i>
                                        </button>

                                        <div class="space-y-1.5 min-w-0 flex-1">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="inline-flex items-center gap-1 font-mono text-xs font-bold px-2 py-0.5 rounded bg-white border border-gray-200 text-gray-800">
                                                    <i data-lucide="clock" class="w-3 h-3 text-gray-400" aria-hidden="true"></i>
                                                    {{ substr((string) $apt->time, 0, 5) }}
                                                </span>
                                                <span class="text-xs font-bold text-gray-400">#{{ $apt->id }}</span>
                                                <span class="text-sm font-bold text-gray-900">{{ $apt->service_type }}</span>

                                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md text-xs font-semibold border
                                                    {{ $apt->status === 'completed'  ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                                                      ($apt->status === 'confirmed'  ? 'bg-blue-50 text-blue-700 border-blue-200' :
                                                      ($apt->status === 'cancelled'  ? 'bg-rose-50 text-rose-700 border-rose-200' :
                                                      'bg-amber-50 text-amber-700 border-amber-200')) }}">
                                                    {{ ucfirst($apt->status) }}
                                                </span>

                                                @if($job)
                                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    Job #{{ $job->id }} &bull; {{ ucwords(str_replace('_', ' ', $job->current_stage)) }}
                                                </span>
                                                @endif
                                                @if($inv)
                                                <span class="text-[11px] font-semibold px-2 py-0.5 rounded border
                                                    {{ $inv->status === 'paid' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($inv->status === 'partial' ? 'bg-amber-50 text-amber-700 border-amber-200' : 'bg-rose-50 text-rose-700 border-rose-200') }}">
                                                    {{ $inv->invoice_number }} &bull; {{ ucfirst($inv->status) }}
                                                </span>
                                                @endif
                                            </div>

                                            <div class="flex items-center gap-3 flex-wrap text-xs text-gray-600">
                                                <div class="flex items-center gap-1.5">
                                                    <span class="font-mono font-bold text-gray-900 bg-white px-2 py-0.5 rounded border border-gray-200">
                                                        {{ $apt->vehicle->plate_number ?? '—' }}
                                                    </span>
                                                    @if($apt->vehicle)
                                                        @if($apt->vehicle->isFleet())
                                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200">
                                                            Fleet: {{ $apt->vehicle->company->name ?? 'Corporate' }}
                                                        </span>
                                                        @else
                                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200">
                                                            Individual
                                                        </span>
                                                        @endif
                                                    @endif
                                                    <span class="text-gray-500">{{ $apt->vehicle->brand ?? '' }} {{ $apt->vehicle->model ?? '' }}</span>
                                                </div>

                                                <span class="text-gray-300">|</span>

                                                <div class="flex items-center gap-1.5">
                                                    @if($apt->is_walkin)
                                                        <span class="font-semibold text-gray-900">{{ $apt->walkin_name ?? 'Walk-in Customer' }}</span>
                                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 uppercase">Walk-in</span>
                                                        <span class="text-gray-500">{{ $apt->walkin_contact ?? '' }}</span>
                                                    @else
                                                        @if(($apt->user->role ?? '') === 'corporate' && $apt->user->company)
                                                            <span class="font-bold text-gray-900">{{ $apt->user->company->name }}</span>
                                                            <span class="text-gray-500">(PIC: {{ $apt->user->name }})</span>
                                                        @else
                                                            <span class="font-semibold text-gray-900">{{ $apt->user->name ?? '—' }}</span>
                                                        @endif
                                                        <span class="text-gray-500">{{ $apt->user->contact_no ?? $apt->user->email ?? '' }}</span>
                                                    @endif
                                                </div>
                                            </div>

                                            @if($aptNote)
                                            <p class="text-xs text-gray-500 line-clamp-1">
                                                <span class="font-semibold text-gray-600">Symptom:</span> {{ $aptNote }}
                                            </p>
                                            @endif
                                        </div>
                                    </div>

                                    {{-- Appointment Node Actions --}}
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <a href="/{{ $rolePrefix }}/appointments/{{ $apt->id }}"
                                            class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                                            <i data-lucide="eye" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i> Details
                                        </a>

                                        @if($apt->status !== 'completed' && $apt->status !== 'cancelled')
                                        <div class="relative inline-block text-left" x-data="{ open: false, dropUp: false }" @click.outside="open = false">
                                            <button type="button" @click="open = !open; if(open) { dropUp = ($el.getBoundingClientRect().bottom + 180 > window.innerHeight); }" class="p-1.5 rounded-lg border border-gray-200 bg-white hover:bg-gray-100 text-gray-600 transition">
                                                <i data-lucide="more-vertical" class="w-4 h-4" aria-hidden="true"></i>
                                            </button>
                                            <div x-show="open" x-transition
                                                :class="dropUp ? 'bottom-full mb-1' : 'top-full mt-1'"
                                                class="absolute right-0 w-48 bg-white rounded-xl shadow-lg border border-gray-200 py-1.5 z-30 text-left"
                                                style="display:none">
                                                @if($apt->status === 'pending')
                                                    <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/confirm" onsubmit="return confirmSubmit(event, {title: 'Confirm Appointment', message: 'Confirm this appointment and reserve shop bay?', confirmLabel: 'Confirm'});">
                                                        @csrf @method('PATCH')
                                                        <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-blue-600 hover:bg-blue-50">
                                                            <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Confirm Appointment
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/cancel" onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                                        @csrf @method('PATCH')
                                                        <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 border-t border-gray-100">
                                                            <i data-lucide="x-circle" class="w-4 h-4" aria-hidden="true"></i> Cancel Booking
                                                        </button>
                                                    </form>
                                                @elseif($apt->status === 'confirmed')
                                                    @if(!$job)
                                                    <a href="/{{ $rolePrefix }}/job-cards/create?appointment_id={{ $apt->id }}"
                                                        class="flex items-center gap-2 px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                                                        <i data-lucide="clipboard-plus" class="w-4 h-4" aria-hidden="true"></i> Create Job Card
                                                    </a>
                                                    @else
                                                    <a href="/{{ $rolePrefix }}/job-cards/{{ $job->id }}"
                                                        class="flex items-center gap-2 px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                                                        <i data-lucide="clipboard-list" class="w-4 h-4" aria-hidden="true"></i> View Job #{{ $job->id }}
                                                    </a>
                                                    @endif
                                                    <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/complete" onsubmit="return confirmSubmit(event, {title: 'Complete Appointment', message: 'Mark this appointment as completed?', confirmLabel: 'Mark Completed'});">
                                                        @csrf @method('PATCH')
                                                        <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">
                                                            <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Mark Completed
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/cancel" onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                                        @csrf @method('PATCH')
                                                        <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 border-t border-gray-100">
                                                            <i data-lucide="x-circle" class="w-4 h-4" aria-hidden="true"></i> Cancel Booking
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </div>
                                        @endif
                                    </div>
                                </div>

                                {{-- Child Level 1 & 2: Job Card -> Invoice --}}
                                <div x-show="openLifecycle" x-transition.opacity class="ml-3 sm:ml-6 pl-4 border-l-2 border-blue-200/80 space-y-2.5 mt-3 pt-1">
                                    @if($job)
                                        <div class="relative bg-white rounded-lg border border-blue-100 p-3 shadow-sm">
                                            <span class="absolute -left-4 top-5 w-4 border-t-2 border-blue-200/80" aria-hidden="true"></span>
                                            <div class="flex items-center justify-between flex-wrap gap-2">
                                                <div class="flex items-center gap-2 flex-wrap">
                                                    <span class="inline-flex items-center gap-1.5 text-xs font-bold text-indigo-800">
                                                        <i data-lucide="wrench" class="w-3.5 h-3.5 text-indigo-600" aria-hidden="true"></i>
                                                        Job Card #{{ $job->id }}
                                                    </span>
                                                    <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                        {{ ucwords(str_replace('_', ' ', $job->current_stage)) }}
                                                    </span>
                                                    <span class="text-xs text-gray-600">
                                                        Tech: <span class="font-semibold text-gray-800">{{ $job->staff->name ?? 'Unassigned' }}</span>
                                                    </span>
                                                    <span class="text-xs text-gray-600">
                                                        Bay: <span class="font-semibold text-gray-800">{{ $job->bay_number ?? 'No bay assigned' }}</span>
                                                    </span>
                                                    <span class="text-xs font-bold text-gray-900">
                                                        RM {{ number_format((float) $job->total_cost, 2) }}
                                                    </span>
                                                    @if($job->quote_status)
                                                    <span class="text-[11px] font-semibold px-2 py-0.5 rounded bg-purple-50 text-purple-700 border border-purple-200">
                                                        Quote: {{ ucfirst($job->quote_status) }}
                                                    </span>
                                                    @endif
                                                </div>
                                                <a href="/{{ $rolePrefix }}/job-cards/{{ $job->id }}"
                                                    class="text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline inline-flex items-center gap-1">
                                                    Open Job Card <i data-lucide="arrow-up-right" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                </a>
                                            </div>

                                            {{-- Child Level 2: Invoice --}}
                                            <div class="ml-3 sm:ml-5 pl-4 border-l-2 border-emerald-200/80 mt-2.5 pt-0.5">
                                                @if($inv)
                                                <div class="relative bg-emerald-50/40 rounded-lg border border-emerald-200/80 px-3 py-2 flex items-center justify-between flex-wrap gap-2">
                                                    <span class="absolute -left-4 top-4 w-4 border-t-2 border-emerald-200/80" aria-hidden="true"></span>
                                                    <div class="flex items-center gap-2 flex-wrap text-xs">
                                                        <span class="inline-flex items-center gap-1 font-mono font-bold text-gray-900">
                                                            <i data-lucide="receipt" class="w-3.5 h-3.5 text-emerald-600" aria-hidden="true"></i>
                                                            {{ $inv->invoice_number }}
                                                        </span>
                                                        <span class="text-[11px] font-bold px-2 py-0.5 rounded border
                                                            {{ $inv->status === 'paid' ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : ($inv->status === 'partial' ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-rose-100 text-rose-800 border-rose-300') }}">
                                                            {{ ucfirst($inv->status) }}
                                                        </span>
                                                        <span class="text-gray-700">Total: <strong class="text-gray-900">RM {{ number_format((float) $inv->total, 2) }}</strong></span>
                                                        <span class="text-gray-600">Paid: RM {{ number_format((float) $inv->amount_paid, 2) }}</span>
                                                        @if($inv->balance > 0)
                                                        <span class="text-rose-700 font-semibold">Balance: RM {{ number_format((float) $inv->balance, 2) }}</span>
                                                        @endif
                                                    </div>
                                                    <a href="/{{ $rolePrefix }}/invoices/{{ $inv->id }}"
                                                        class="text-xs font-semibold text-emerald-700 hover:text-emerald-900 hover:underline inline-flex items-center gap-1">
                                                        View Invoice <i data-lucide="arrow-up-right" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                                    </a>
                                                </div>
                                                @else
                                                <div class="relative rounded-lg border border-dashed border-gray-200 bg-gray-50/70 px-3 py-2 text-xs text-gray-500">
                                                    <span class="absolute -left-4 top-4 w-4 border-t-2 border-emerald-200/80" aria-hidden="true"></span>
                                                    Invoice not generated yet
                                                </div>
                                                @endif
                                            </div>
                                        </div>
                                    @else
                                        <div class="relative rounded-lg border border-dashed border-gray-200 bg-white px-3 py-2.5 flex items-center justify-between flex-wrap gap-2">
                                            <span class="absolute -left-4 top-4 w-4 border-t-2 border-blue-200/80" aria-hidden="true"></span>
                                            <span class="text-xs text-gray-500">No Job Card created yet</span>
                                            @if($apt->status === 'confirmed')
                                            <a href="/{{ $rolePrefix }}/job-cards/create?appointment_id={{ $apt->id }}"
                                                class="text-xs font-semibold bg-slate-900 text-white px-2.5 py-1 rounded-lg hover:bg-slate-800 transition inline-flex items-center gap-1">
                                                <i data-lucide="clipboard-plus" class="w-3.5 h-3.5" aria-hidden="true"></i> Create Job Card
                                            </a>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
                @endforeach
            </div>
        </div>
        @empty
        <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm py-12 text-center">
            <x-empty-state icon="calendar" title="No appointments found" subtitle="Try adjusting your search criteria or filter tabs." />
        </div>
        @endforelse

        @if($appointments->hasPages())
        <div class="bg-white rounded-xl border border-gray-200/80 shadow-sm px-5 py-4">
            {{ $appointments->links() }}
        </div>
        @endif
    </div>
@else
<div class="bg-white rounded-xl border border-gray-200/80 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
    <table class="w-full text-left">
        <thead>
            <tr class="bg-gray-50/80 text-xs font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-100">
                <th scope="col" class="px-5 py-3.5">Schedule</th>
                <th scope="col" class="px-5 py-3.5">Service Requested</th>
                <th scope="col" class="px-5 py-3.5">Vehicle</th>
                @if(auth()->user()->role === 'admin' || auth()->user()->role === 'coordinator')
                <th scope="col" class="px-5 py-3.5">Customer / Contact</th>
                @endif
                <th scope="col" class="px-5 py-3.5">Status</th>
                <th scope="col" class="px-5 py-3.5 text-right">Actions</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($appointments as $apt)
            <tr class="hover:bg-gray-50/60 transition">
                <td class="px-5 py-4">
                    <p class="font-bold text-sm text-gray-900">{{ \Carbon\Carbon::parse($apt->date)->format('d M Y') }}</p>
                    <p class="text-xs font-medium text-gray-500 flex items-center gap-1 mt-0.5">
                        <i data-lucide="clock" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i>
                        {{ $apt->time }}
                    </p>
                </td>
                <td class="px-5 py-4">
                    <span class="text-sm font-semibold text-gray-800">{{ $apt->service_type }}</span>
                    @if($apt->notes)
                    @php
                        $displayNote = $apt->notes;
                        if (str_contains($displayNote, 'Customer Complaint & Symptoms:')) {
                            $displayNote = \Illuminate\Support\Str::after($displayNote, 'Customer Complaint & Symptoms:');
                            $displayNote = trim(explode('•', explode("\n", $displayNote)[0])[0]);
                        }
                    @endphp
                    <p class="text-xs text-gray-500 mt-0.5 line-clamp-1" title="{{ $displayNote }}">
                        <span class="font-semibold text-gray-600">Symptom:</span> {{ $displayNote }}
                    </p>
                    @endif
                </td>
                <td class="px-5 py-4">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-2 py-0.5 rounded border border-gray-200">
                            {{ $apt->vehicle->plate_number ?? '—' }}
                        </span>
                        @if($apt->vehicle)
                            @if($apt->vehicle->isFleet())
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 inline-flex items-center gap-1">
                                    <i data-lucide="building-2" class="w-2.5 h-2.5 text-amber-600" aria-hidden="true"></i> Fleet: {{ $apt->vehicle->company->name ?? 'Corporate' }}
                                </span>
                            @else
                                <span class="text-[10px] font-bold px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 inline-flex items-center gap-1">
                                    <i data-lucide="user" class="w-2.5 h-2.5 text-emerald-600" aria-hidden="true"></i> Individual
                                </span>
                            @endif
                        @endif
                    </div>
                    <p class="text-xs text-gray-500 mt-1">{{ $apt->vehicle->brand ?? '' }} {{ $apt->vehicle->model ?? '' }}</p>
                </td>
                @if(auth()->user()->role === 'admin' || auth()->user()->role === 'coordinator')
                <td class="px-5 py-4">
                    @if($apt->is_walkin)
                        <div class="flex items-center gap-2">
                            <span class="text-sm font-semibold text-gray-900">{{ $apt->walkin_name ?? 'Walk-in Customer' }}</span>
                            <span class="text-[11px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 uppercase">Walk-in</span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $apt->walkin_contact ?? 'No phone' }}</p>
                    @else
                        <div class="flex items-center gap-2 flex-wrap">
                            @if(($apt->user->role ?? '') === 'corporate' && $apt->user->company)
                                <span class="text-sm font-bold text-gray-900">{{ $apt->user->company->name }}</span>
                                <span class="text-[11px] font-bold px-1.5 py-0.5 rounded border uppercase bg-amber-50 text-amber-800 border-amber-200">
                                    PIC: {{ $apt->user->name }}
                                </span>
                            @else
                                <span class="text-sm font-semibold text-gray-900">{{ $apt->user->name ?? '—' }}</span>
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded border uppercase bg-emerald-50 text-emerald-700 border-emerald-200">
                                    Individual
                                </span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $apt->user->contact_no ?? $apt->user->email ?? '—' }}</p>
                    @endif
                </td>
                @endif
                <td class="px-5 py-4">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold border
                        {{ $apt->status === 'completed'  ? 'bg-emerald-50 text-emerald-700 border-emerald-200' :
                          ($apt->status === 'confirmed'  ? 'bg-blue-50 text-blue-700 border-blue-200' :
                          ($apt->status === 'cancelled'  ? 'bg-rose-50 text-rose-700 border-rose-200' :
                          'bg-amber-50 text-amber-700 border-amber-200')) }}">
                        <span class="w-1.5 h-1.5 rounded-full
                            {{ $apt->status === 'completed' ? 'bg-emerald-500' :
                              ($apt->status === 'confirmed' ? 'bg-blue-500' :
                              ($apt->status === 'cancelled' ? 'bg-rose-500' : 'bg-amber-500')) }}"></span>
                        {{ ucfirst($apt->status) }}
                    </span>
                </td>

                {{-- ACTION COLUMN --}}
                <td class="px-5 py-4 text-right">
                    @if(in_array(auth()->user()->role, ['admin', 'coordinator']))
                        @php $rolePrefix = auth()->user()->role === 'coordinator' ? 'coordinator' : 'admin'; @endphp
                        <div class="flex items-center justify-end gap-1.5">
                            <a href="/{{ $rolePrefix }}/appointments/{{ $apt->id }}"
                                class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                                <i data-lucide="eye" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i> Details
                            </a>

                            @if($apt->status !== 'completed' && $apt->status !== 'cancelled')
                            <div class="relative inline-block text-left" x-data="{ open: false, dropUp: false }" @click.outside="open = false">
                                <button @click="open = !open; if(open) { dropUp = ($el.getBoundingClientRect().bottom + 180 > window.innerHeight); }" class="p-1.5 rounded-lg border border-gray-200 hover:bg-gray-100 text-gray-600 transition">
                                    <i data-lucide="more-vertical" class="w-4 h-4" aria-hidden="true"></i>
                                </button>
                                <div x-show="open" x-transition
                                    :class="dropUp ? 'bottom-full mb-1' : 'top-full mt-1'"
                                    class="absolute right-0 w-48 bg-white rounded-xl shadow-lg border border-gray-200 py-1.5 z-30 text-left"
                                    style="display:none">
                                    @if($apt->status === 'pending')
                                        <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/confirm" onsubmit="return confirmSubmit(event, {title: 'Confirm Appointment', message: 'Confirm this appointment and reserve shop bay?', confirmLabel: 'Confirm'});">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-blue-600 hover:bg-blue-50">
                                                <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Confirm Appointment
                                            </button>
                                        </form>
                                        <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/cancel" onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 border-t border-gray-100">
                                                <i data-lucide="x-circle" class="w-4 h-4" aria-hidden="true"></i> Cancel Booking
                                            </button>
                                        </form>
                                    @elseif($apt->status === 'confirmed')
                                        @if(!$apt->jobCard && in_array(auth()->user()->role, ['admin', 'coordinator']))
                                        <a href="/{{ $rolePrefix }}/job-cards/create?appointment_id={{ $apt->id }}"
                                            class="flex items-center gap-2 px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                                            <i data-lucide="clipboard-plus" class="w-4 h-4" aria-hidden="true"></i> Create Job Card
                                        </a>
                                        @elseif($apt->jobCard)
                                        @php
                                            $jobCardLink = auth()->user()->role === 'coordinator'
                                                ? "/coordinator/job-cards/{$apt->jobCard->id}"
                                                : "/admin/job-cards/{$apt->jobCard->id}";
                                        @endphp
                                        <a href="{{ $jobCardLink }}"
                                            class="flex items-center gap-2 px-4 py-2 text-xs font-semibold text-slate-800 hover:bg-slate-50">
                                            <i data-lucide="clipboard-list" class="w-4 h-4" aria-hidden="true"></i> View Job #{{ $apt->jobCard->id }}
                                        </a>
                                        @endif
                                        <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/complete" onsubmit="return confirmSubmit(event, {title: 'Complete Appointment', message: 'Mark this appointment as completed?', confirmLabel: 'Mark Completed'});">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">
                                                <i data-lucide="check-circle" class="w-4 h-4" aria-hidden="true"></i> Mark Completed
                                            </button>
                                        </form>
                                        <form method="POST" action="/{{ $rolePrefix }}/appointments/{{ $apt->id }}/cancel" onsubmit="return confirmSubmit(event, {title: 'Cancel Booking', message: 'Are you sure you want to cancel this booking?', confirmLabel: 'Cancel Booking'});">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="w-full flex items-center gap-2 px-4 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 border-t border-gray-100">
                                                <i data-lucide="x-circle" class="w-4 h-4" aria-hidden="true"></i> Cancel Booking
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                            @endif
                        </div>
                    @else
                        @php
                            $detailUrl = auth()->user()->role === 'corporate'
                                ? "/client/appointments/{$apt->id}"
                                : "/customer/appointments/{$apt->id}";
                        @endphp
                        <a href="{{ $detailUrl }}"
                            class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-1.5 rounded-lg shadow-sm transition inline-flex items-center gap-1.5">
                            <i data-lucide="eye" class="w-3.5 h-3.5 text-gray-400" aria-hidden="true"></i> Details
                        </a>
                    @endif
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="6" class="py-12 text-center">
                    <x-empty-state icon="calendar" title="No appointments found" subtitle="Try adjusting your search criteria or filter tabs." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>
    @if($appointments->hasPages())
    <div class="px-5 py-4 border-t border-gray-100 bg-gray-50/50">
        {{ $appointments->links() }}
    </div>
    @endif
</div>
@endif
@endsection