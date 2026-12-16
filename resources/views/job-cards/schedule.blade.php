@extends('layouts.app')
@section('page-title', 'Job Schedule (EDF)')

@section('content')

<div class="mb-5 p-4 bg-blue-50/70 border border-blue-200/80 rounded-xl flex items-center gap-3 text-sm text-blue-800">
    <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center shrink-0 text-blue-700">
        <i data-lucide="calendar-clock" class="w-4 h-4" aria-hidden="true"></i>
    </div>
    <div class="leading-relaxed">
        <strong class="font-bold">Earliest Deadline First (EDF) Dispatch:</strong> In-flight repair work orders sorted dynamically by nearest estimated completion time so urgent service commitments remain on schedule.
    </div>
</div>

{{-- Live Workshop Bay Occupancy --}}
@php
    $schedPrefix = match (auth()->user()->role) {
        'admin' => 'admin',
        'coordinator' => 'coordinator',
        default => 'staff',
    };
@endphp
<div class="mb-6">
    <div class="flex items-center justify-between mb-2.5">
        <h3 class="text-xs font-bold uppercase tracking-wider text-gray-500">Live Workshop Bay Occupancy</h3>
        <span class="text-xs text-gray-500">{{ $bayOccupancy->count() }} / {{ count(\App\Models\JobCard::BAYS) }} bays occupied</span>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
        @foreach(\App\Models\JobCard::BAYS as $bay)
        @php $occ = $bayOccupancy->get($bay); @endphp
        @if($occ)
        <a href="/{{ $schedPrefix }}/job-cards/{{ $occ->id }}"
            class="block bg-white border-2 border-blue-200 rounded-xl p-3 shadow-sm hover:border-blue-400 transition">
            <p class="text-[11px] font-bold text-blue-700 truncate">{{ $bay }}</p>
            <p class="font-mono text-xs font-extrabold text-gray-900 mt-1">{{ $occ->vehicle?->plate_number ?? 'Job #' . $occ->id }}</p>
            <p class="text-[11px] text-gray-500 truncate mt-0.5">{{ $occ->staff?->name ?? 'Unassigned' }}</p>
            <span class="inline-block mt-1.5 text-[10px] font-bold uppercase px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">
                {{ ucfirst(str_replace('_', ' ', $occ->current_stage)) }}
            </span>
        </a>
        @else
        <div class="bg-emerald-50/50 border border-emerald-200 rounded-xl p-3">
            <p class="text-[11px] font-bold text-gray-700 truncate">{{ $bay }}</p>
            <p class="text-xs font-bold text-emerald-700 mt-2">Available</p>
        </div>
        @endif
        @endforeach
    </div>
</div>

<div class="bg-white rounded-xl border border-gray-200/80 shadow-sm overflow-hidden">
    <div class="px-6 py-4 border-b border-gray-100 flex justify-between items-center flex-wrap gap-3">
        <div>
            <h2 class="text-xl font-bold text-gray-900 tracking-tight">Active Jobs by Deadline Priority</h2>
            <p class="text-xs text-gray-500 mt-0.5">Shop floor dispatch order and update health</p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <a href="/{{ $schedPrefix }}/job-cards/board"
                class="bg-white border border-gray-200 text-gray-700 px-3.5 py-1.5 rounded-xl text-xs font-semibold hover:bg-gray-50 transition shadow-sm inline-flex items-center gap-1.5">
                <i data-lucide="kanban" class="w-3.5 h-3.5 text-purple-600" aria-hidden="true"></i> Kanban Board
            </a>
            @if(in_array(auth()->user()->role, ['admin', 'coordinator'], true))
            <a href="/{{ $schedPrefix }}/job-cards"
                class="bg-white border border-gray-200 text-gray-700 px-3.5 py-1.5 rounded-xl text-xs font-semibold hover:bg-gray-50 transition shadow-sm inline-flex items-center gap-1.5">
                <i data-lucide="list" class="w-3.5 h-3.5 text-gray-500" aria-hidden="true"></i> Table View
            </a>
            @endif
            <span class="text-xs font-semibold px-3 py-1.5 rounded-full bg-slate-900 text-white shadow-sm">
                {{ $jobs->count() }} active orders
            </span>
        </div>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-left">
        <thead>
            <tr class="bg-gray-50/80 text-xs font-semibold uppercase tracking-wider text-gray-500 border-b border-gray-100">
                <th scope="col" class="px-5 py-3.5 w-12 text-center">Rank</th>
                <th scope="col" class="px-5 py-3.5">Vehicle</th>
                <th scope="col" class="px-5 py-3.5">Job Type</th>
                <th scope="col" class="px-5 py-3.5">Assigned Mechanic</th>
                <th scope="col" class="px-5 py-3.5">Current Stage</th>
                <th scope="col" class="px-5 py-3.5">Target Deadline</th>
                <th scope="col" class="px-5 py-3.5">Activity Health</th>
                <th scope="col" class="px-5 py-3.5 text-right">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            @forelse($jobs as $i => $job)
            @php
                $overdue = $job->estimated_completion && $job->estimated_completion->isPast();
                $urgent  = $job->estimated_completion && !$overdue && now()->diffInHours($job->estimated_completion, false) <= 2;
                $rowClass = $overdue ? 'bg-rose-50/30' : ($urgent ? 'bg-amber-50/30' : '');
            @endphp
            <tr class="hover:bg-gray-50/60 transition {{ $rowClass }}">
                <td class="px-5 py-4 text-center font-mono text-sm font-bold text-gray-400">#{{ $i + 1 }}</td>
                <td class="px-5 py-4">
                    <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-2 py-0.5 rounded border border-gray-200">
                        {{ $job->vehicle->plate_number ?? '—' }}
                    </span>
                    <p class="text-xs text-gray-500 mt-1">{{ $job->vehicle->brand ?? '' }} {{ $job->vehicle->model ?? '' }}</p>
                    @if($job->bay_number)
                    <span class="inline-block mt-1 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200">
                        {{ $job->bay_number }}
                    </span>
                    @endif
                </td>
                <td class="px-5 py-4 text-sm font-semibold text-gray-900">
                    {{ $job->jobType->name ?? $job->appointment->service_type ?? '—' }}
                </td>
                <td class="px-5 py-4 text-sm font-semibold text-gray-800">
                    {{ $job->staff->name ?? 'Unassigned' }}
                </td>
                <td class="px-5 py-4">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold border
                        {{ $job->current_stage === 'repairing' ? 'bg-blue-50 text-blue-700 border-blue-200' :
                          ($job->current_stage === 'quality_check' ? 'bg-purple-50 text-purple-700 border-purple-200' :
                          ($job->current_stage === 'awaiting_approval' ? 'bg-orange-50 text-orange-700 border-orange-200' :
                          ($job->current_stage === 'waiting_parts' ? 'bg-rose-50 text-rose-700 border-rose-200' :
                          'bg-amber-50 text-amber-700 border-amber-200'))) }}">
                        <span class="w-1.5 h-1.5 rounded-full
                            {{ $job->current_stage === 'repairing' ? 'bg-blue-500' :
                              ($job->current_stage === 'quality_check' ? 'bg-purple-500' :
                              ($job->current_stage === 'awaiting_approval' ? 'bg-orange-500' :
                              ($job->current_stage === 'waiting_parts' ? 'bg-rose-500' : 'bg-amber-500'))) }}"></span>
                        {{ ucfirst(str_replace('_',' ',$job->current_stage)) }}
                    </span>
                </td>
                <td class="px-5 py-4">
                    @if($job->estimated_completion)
                    <p class="text-sm font-bold {{ $overdue ? 'text-rose-600' : ($urgent ? 'text-amber-700' : 'text-gray-900') }}">
                        {{ $job->estimated_completion->format('d M, H:i') }}
                    </p>
                    @if($overdue)
                    <span class="inline-block mt-0.5 text-[11px] font-bold text-rose-600 uppercase bg-rose-50 border border-rose-200 px-1.5 py-0.5 rounded">
                        Overdue
                    </span>
                    @elseif($urgent)
                    <span class="inline-block mt-0.5 text-[11px] font-bold text-amber-700 uppercase bg-amber-50 border border-amber-200 px-1.5 py-0.5 rounded">
                        Due soon
                    </span>
                    @endif
                    @else
                    <span class="text-gray-400 text-xs">No deadline set</span>
                    @endif
                </td>
                <td class="px-5 py-4">
                    @if($job->is_stale)
                    <span class="inline-flex items-center gap-1.5 text-xs bg-rose-50 text-rose-700 border border-rose-200 px-2.5 py-1 rounded-full font-bold">
                        <i data-lucide="alarm-clock" class="w-3.5 h-3.5 text-rose-500 animate-pulse" aria-hidden="true"></i> {{ $job->hours_since_update }}h inactive
                    </span>
                    @else
                    <span class="text-xs font-medium text-gray-500">Updated {{ $job->hours_since_update }}h ago</span>
                    @endif
                </td>
                <td class="px-5 py-4 text-right">
                    <a href="/{{ $schedPrefix }}/job-cards/{{ $job->id }}"
                        class="text-xs font-semibold bg-white border border-gray-200 text-gray-700 hover:bg-gray-50 px-3 py-1.5 rounded-lg shadow-sm transition">
                        Open &rarr;
                    </a>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8" class="py-12 text-center">
                    <x-empty-state icon="check-circle" title="All caught up" subtitle="No active jobs are currently awaiting completion." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>
@endsection