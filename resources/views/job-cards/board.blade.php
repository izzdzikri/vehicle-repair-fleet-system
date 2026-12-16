@extends('layouts.app')
@section('page-title', 'Job Board')

@push('head')
<style>
.kanban-board-wrapper {
    container: kanban / inline-size;
}
.kanban-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
    gap: 0.875rem;
    align-items: start;
}
@container kanban (inline-size >= 1480px) {
    .kanban-grid[data-visible-cols="7"] {
        grid-template-columns: repeat(7, minmax(0, 1fr));
    }
    .kanban-grid[data-visible-cols="6"] {
        grid-template-columns: repeat(6, minmax(0, 1fr));
    }
}
@container kanban (inline-size >= 1220px) and (inline-size < 1480px) {
    .kanban-grid[data-visible-cols="6"] {
        grid-template-columns: repeat(6, minmax(0, 1fr));
    }
}
.kanban-scroll {
    display: flex;
    gap: 0.875rem;
    overflow-x: auto;
    align-items: flex-start;
    padding-bottom: 1.5rem;
    scroll-snap-type: x proximity;
    scrollbar-gutter: stable;
}
.kanban-scroll > .kanban-col-shell {
    flex: 0 0 clamp(240px, 22cqi, 290px);
    scroll-snap-align: start;
}
.kanban-column {
    overscroll-behavior: contain;
    scrollbar-gutter: stable;
}
</style>
@endpush

@section('content')

@php
    $prefix = match (auth()->user()->role) {
        'admin' => '/admin',
        'coordinator' => '/coordinator',
        default => '/staff',
    };
    $user   = auth()->user();
    $stageLabels = [
        'received' => 'Received', 'diagnosing' => 'Diagnosing', 'awaiting_approval' => 'Awaiting Approval', 'waiting_parts' => 'Waiting Parts',
        'repairing' => 'Repairing', 'quality_check' => 'Quality Check', 'completed' => 'Completed',
    ];
    $stageAccents = [
        'received' => 'border-t-4 border-t-amber-400',
        'diagnosing' => 'border-t-4 border-t-blue-400',
        'awaiting_approval' => 'border-t-4 border-t-orange-400',
        'waiting_parts' => 'border-t-4 border-t-rose-400',
        'repairing' => 'border-t-4 border-t-indigo-500',
        'quality_check' => 'border-t-4 border-t-cyan-400',
        'completed' => 'border-t-4 border-t-emerald-500',
    ];
    $stageDots = [
        'received' => 'bg-amber-400',
        'diagnosing' => 'bg-blue-400',
        'awaiting_approval' => 'bg-orange-400',
        'waiting_parts' => 'bg-rose-400',
        'repairing' => 'bg-indigo-500',
        'quality_check' => 'bg-cyan-400',
        'completed' => 'bg-emerald-500',
    ];
@endphp

<div x-data="kanbanLayoutControls()">
<div class="flex justify-between items-center mb-6 flex-wrap gap-4">
    <div>
        <h2 class="text-2xl font-extrabold text-gray-900 tracking-tight">Workshop Kanban Board</h2>
        <p class="text-sm text-gray-500 mt-1">Live visual pipeline of active repairs and bay transitions</p>
    </div>
    <div class="flex items-center gap-2 flex-wrap">
        <div class="inline-flex items-center rounded-xl border border-gray-200 bg-white p-0.5 shadow-sm" role="group" aria-label="Board layout">
            <button type="button" @click="setLayout('grid')" :aria-pressed="(layout === 'grid').toString()"
                :class="layout === 'grid' ? 'bg-slate-900 text-white' : 'text-gray-600 hover:text-gray-900'"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                <i data-lucide="layout-grid" class="w-3.5 h-3.5" aria-hidden="true"></i> Fit Screen
            </button>
            <button type="button" @click="setLayout('scroll')" :aria-pressed="(layout === 'scroll').toString()"
                :class="layout === 'scroll' ? 'bg-slate-900 text-white' : 'text-gray-600 hover:text-gray-900'"
                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                <i data-lucide="columns-3" class="w-3.5 h-3.5" aria-hidden="true"></i> Scroll Row
            </button>
        </div>
        <button type="button" @click="toggleCompleted()" :aria-pressed="hideCompleted.toString()"
            :class="hideCompleted ? 'bg-emerald-50 border-emerald-300 text-emerald-800' : 'bg-white border-gray-200 text-gray-700 hover:bg-gray-50'"
            class="border px-3.5 py-2 rounded-xl text-xs font-semibold transition shadow-sm flex items-center gap-1.5">
            <i data-lucide="eye-off" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span x-text="hideCompleted ? 'Show Completed' : 'Hide Completed'">Hide Completed</span>
        </button>
        <a href="{{ $prefix }}/job-cards/schedule"
            class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2 rounded-xl text-xs font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-1.5">
            <i data-lucide="calendar-clock" class="w-4 h-4 text-blue-600" aria-hidden="true"></i> Job Schedule (EDF)
        </a>
        @if(in_array($user->role, ['admin', 'coordinator'], true))
        <a href="{{ $prefix }}/job-cards"
            class="bg-white border border-gray-200 text-gray-700 px-3.5 py-2 rounded-xl text-xs font-semibold hover:bg-gray-50 transition shadow-sm flex items-center gap-1.5">
            <i data-lucide="list" class="w-4 h-4 text-gray-500" aria-hidden="true"></i> Table View
        </a>
        @endif
    </div>
</div>

<div class="mb-5 p-4 bg-blue-50/70 border border-blue-200/80 rounded-xl flex items-center gap-3 text-sm text-blue-800">
    <div class="w-8 h-8 rounded-lg bg-blue-100 flex items-center justify-center shrink-0 text-blue-700">
        <i data-lucide="info" class="w-4 h-4" aria-hidden="true"></i>
    </div>
    <div class="leading-relaxed">
        <strong class="font-bold">Interactive Kanban:</strong> Drag any job card across stage columns or use the stage selector on each card to update its status.
        @if($user->role === 'staff' && !$user->hasPermission('job_cards.manage_all'))
        <span class="block text-xs text-blue-700 mt-0.5 flex items-center gap-1">
            <i data-lucide="lock" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
            <span>Locked cards belong to fellow mechanics and are view-only.</span>
        </span>
        @endif
    </div>
</div>

<div id="kanban-live-status" class="sr-only" role="status" aria-live="polite"></div>

<div class="kanban-board-wrapper">
<div :class="layout === 'scroll' ? 'kanban-scroll' : 'kanban-grid'" :data-visible-cols="hideCompleted ? '6' : '7'" class="pb-6">
    @foreach($stages as $stage)
    <div class="kanban-col-shell min-w-0 flex flex-col" @if($stage === 'completed') x-show="!hideCompleted" @endif>
        <div class="flex items-center justify-between gap-2 mb-2.5 px-2 min-w-0">
            <div class="flex items-center gap-2 min-w-0">
                <span class="w-2 h-2 rounded-full shrink-0 {{ $stageDots[$stage] }}"></span>
                <h3 class="text-xs font-bold uppercase tracking-wider text-gray-700 truncate">{{ $stageLabels[$stage] }}</h3>
            </div>
            <span id="count-{{ $stage }}" class="text-xs font-bold px-2 py-0.5 rounded-full bg-gray-200/80 text-gray-700 shrink-0">
                {{ $grouped[$stage]->count() }}
            </span>
        </div>
        <div class="kanban-column bg-gray-100/70 border border-gray-200/80 rounded-xl p-2 space-y-2.5 min-h-[220px] max-h-[68dvh] overflow-y-auto flex-1"
            data-stage="{{ $stage }}">
            @foreach($grouped[$stage] as $job)
            @php
                $overdue  = $job->estimated_completion && $job->estimated_completion->isPast() && $stage !== 'completed';
                $canEdit  = $job->canBeEditedBy($user);
            @endphp
            <div class="kanban-card min-w-0 {{ $canEdit ? '' : 'kanban-locked' }} bg-white rounded-xl border border-gray-200 {{ $stageAccents[$stage] }} shadow-sm p-3.5 transition
                {{ $canEdit ? 'cursor-grab active:cursor-grabbing hover:shadow-md hover:border-gray-300' : 'opacity-75 cursor-not-allowed' }}"
                data-id="{{ $job->id }}">
                <div class="flex justify-between items-start gap-2 mb-2">
                    <span class="font-mono text-xs font-bold text-gray-900 bg-gray-100 px-2 py-0.5 rounded border border-gray-200">
                        {{ $job->vehicle->plate_number ?? '—' }}
                    </span>
                    <div class="flex items-center gap-1.5 shrink-0">
                        @if(!$canEdit)
                        <span class="inline-flex items-center text-xs text-gray-500" title="Assigned to {{ $job->staff->name ?? 'another mechanic' }} — view only">
                            <i data-lucide="lock" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span class="sr-only">View only</span>
                        </span>
                        @endif
                        @if($job->is_stale && $stage !== 'completed')
                        <span class="inline-flex items-center gap-1 text-xs text-amber-600 font-bold" title="No update in {{ $job->hours_since_update }}h">
                            <i data-lucide="clock" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span>Stale</span>
                        </span>
                        @endif
                    </div>
                </div>
                <p class="text-xs text-gray-500 mb-1 truncate">{{ $job->vehicle->brand ?? '' }} {{ $job->vehicle->model ?? '' }}</p>
                <p class="text-sm font-bold text-gray-900 break-words {{ $job->bay_number ? 'mb-2' : 'mb-3' }}">{{ $job->jobType->name ?? 'General Repair' }}</p>
                @if($job->bay_number)
                <p class="mb-3">
                    <span class="inline-flex items-center gap-1 text-[11px] font-semibold px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 max-w-full truncate">
                        <i data-lucide="wrench" class="w-3 h-3 text-slate-500 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">{{ $job->bay_number }}</span>
                    </span>
                </p>
                @endif
                
                <div class="pt-2.5 border-t border-gray-100 flex items-center justify-between gap-2 text-xs min-w-0">
                    <span class="font-medium text-gray-600 flex items-center gap-1 min-w-0">
                        <i data-lucide="user" class="w-3.5 h-3.5 text-gray-400 shrink-0" aria-hidden="true"></i>
                        <span class="truncate">{{ $job->staff->name ?? 'Unassigned' }}</span>
                    </span>
                    @if($job->estimated_completion)
                    <span class="font-semibold shrink-0 {{ $overdue ? 'text-rose-600' : 'text-gray-500' }}">
                        {{ $job->estimated_completion->format('d M, H:i') }}
                    </span>
                    @endif
                </div>

                @if($canEdit)
                <div class="mt-2.5">
                    <label for="stage-select-{{ $job->id }}" class="sr-only">Move job card #{{ $job->id }} to stage</label>
                    <select id="stage-select-{{ $job->id }}"
                        class="kanban-stage-select w-full text-xs font-medium text-gray-700 bg-gray-50 border border-gray-200 rounded-lg px-2 py-1.5 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                        data-id="{{ $job->id }}"
                        data-current-stage="{{ $stage }}"
                        onmousedown="event.stopPropagation()"
                        ontouchstart="event.stopPropagation()">
                        @foreach($stageLabels as $stageKey => $stageLabel)
                        <option value="{{ $stageKey }}" {{ $stageKey === $stage ? 'selected' : '' }}>{{ $stageLabel }}</option>
                        @endforeach
                    </select>
                </div>
                @endif

                <div class="mt-3 pt-2 border-t border-gray-100 flex items-center justify-between gap-2">
                    <span class="text-xs font-mono font-semibold text-gray-400">#{{ $job->id }}</span>
                    <a href="{{ $prefix }}/job-cards/{{ $job->id }}" class="text-xs font-semibold text-blue-600 hover:text-blue-800 hover:underline shrink-0">
                        {{ $canEdit ? 'Manage Card →' : 'View Details →' }}
                    </a>
                </div>
            </div>
            @endforeach
        </div>
    </div>
    @endforeach
</div>
</div>
</div>

@vite('resources/js/kanban.js')
<script>
function kanbanLayoutControls() {
    let savedLayout = 'grid';
    let savedHide = false;
    try {
        savedLayout = localStorage.getItem('workshop_kanban_layout') === 'scroll' ? 'scroll' : 'grid';
        savedHide = localStorage.getItem('workshop_kanban_hide_completed') === '1';
    } catch (e) {}

    return {
        layout: savedLayout,
        hideCompleted: savedHide,

        setLayout(mode) {
            this.layout = mode === 'scroll' ? 'scroll' : 'grid';
            try {
                localStorage.setItem('workshop_kanban_layout', this.layout);
            } catch (e) {}
        },

        toggleCompleted() {
            this.hideCompleted = !this.hideCompleted;
            try {
                localStorage.setItem('workshop_kanban_hide_completed', this.hideCompleted ? '1' : '0');
            } catch (e) {}
        },
    };
}

document.addEventListener('DOMContentLoaded', function () {
    const columns    = document.querySelectorAll('.kanban-column');
    const csrfToken  = document.querySelector('meta[name=csrf-token]').content;
    const prefix     = '{{ $prefix }}';
    const liveStatus = document.getElementById('kanban-live-status');
    const stageNames = @json($stageLabels);
    const stageTopAccents = {
        received: 'border-t-amber-400',
        diagnosing: 'border-t-blue-400',
        awaiting_approval: 'border-t-orange-400',
        waiting_parts: 'border-t-rose-400',
        repairing: 'border-t-indigo-500',
        quality_check: 'border-t-cyan-400',
        completed: 'border-t-emerald-500',
    };
    const allTopAccents = Object.values(stageTopAccents);

    function applyCardAccent(cardEl, stage) {
        if (!cardEl || !stageTopAccents[stage]) return;
        cardEl.classList.remove(...allTopAccents);
        cardEl.classList.add(stageTopAccents[stage]);
    }

    function syncCounts() {
        columns.forEach(col => {
            const badge = document.getElementById('count-' + col.dataset.stage);
            if (badge) badge.textContent = col.children.length;
        });
    }

    function persistStageChange(cardEl, oldCol, oldIndex, oldStage, newStage) {
        const cardId = cardEl.dataset.id;
        const select = cardEl.querySelector('.kanban-stage-select');

        applyCardAccent(cardEl, newStage);

        fetch(`${prefix}/job-cards/${cardId}/stage`, {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ current_stage: newStage }),
        })
        .then(async res => {
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || 'Failed');
            if (select) {
                select.value = newStage;
                select.dataset.currentStage = newStage;
            }
            if (liveStatus) {
                liveStatus.textContent = `Job card #${cardId} moved to ${stageNames[newStage] || newStage}.`;
            }
            return data;
        })
        .catch((err) => {
            notifyToast(err.message || 'Could not update stage. Reverting.', 'error');
            oldCol.insertBefore(cardEl, oldCol.children[oldIndex] || null);
            applyCardAccent(cardEl, oldStage);
            if (select) {
                select.value = oldStage;
                select.dataset.currentStage = oldStage;
            }
            syncCounts();
        });
    }

    columns.forEach(col => {
        new Sortable(col, {
            group: 'kanban',
            animation: 150,
            ghostClass: 'opacity-40',
            // Locked cards (assigned to someone else, not editable by the
            // current user) simply cannot be picked up at all.
            filter: '.kanban-locked',
            preventOnFilter: true,
            onEnd: function (evt) {
                const newStage = evt.to.dataset.stage;
                const oldStage = evt.from.dataset.stage;

                syncCounts();

                if (newStage === oldStage) return;

                persistStageChange(evt.item, evt.from, evt.oldIndex, oldStage, newStage);
            }
        });
    });

    document.querySelectorAll('.kanban-stage-select').forEach(select => {
        select.addEventListener('change', function () {
            const newStage = this.value;
            const oldStage = this.dataset.currentStage;
            if (!newStage || newStage === oldStage) return;

            const cardEl = this.closest('.kanban-card');
            const oldCol = cardEl ? cardEl.closest('.kanban-column') : null;
            const targetCol = document.querySelector(`.kanban-column[data-stage="${newStage}"]`);
            if (!cardEl || !oldCol || !targetCol) return;

            const oldIndex = Array.prototype.indexOf.call(oldCol.children, cardEl);
            targetCol.appendChild(cardEl);
            syncCounts();
            persistStageChange(cardEl, oldCol, oldIndex, oldStage, newStage);
        });
    });
});
</script>
@endsection