<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuickSearchController extends Controller
{
    /**
     * Role- and tenant-scoped global quick search across plates, job cards,
     * appointments, and invoices for the workshop top bar.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $empty = [
            'query' => $q,
            'vehicles' => [],
            'job_cards' => [],
            'appointments' => [],
            'invoices' => [],
        ];

        if (mb_strlen($q) < 2) {
            return response()->json($empty);
        }

        $user = $request->user();
        $role = $user->role;
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
        $strippedId = ltrim($q, '#');
        $numericId = ctype_digit($strippedId) ? (int) $strippedId : null;

        if ($role === 'corporate' && ! $user->company_id) {
            return response()->json($empty);
        }

        $companyUserIds = $role === 'corporate'
            ? User::where('company_id', $user->company_id)->pluck('id')
            : collect();

        // 1. Vehicles (admin, corporate, individual)
        $vehicles = [];
        if (in_array($role, ['admin', 'corporate', 'individual'], true)) {
            $vehicleQuery = Vehicle::with(['owner.company'])
                ->where(function ($query) use ($like, $role) {
                    $query->where('plate_number', 'like', $like)
                        ->orWhere('brand', 'like', $like)
                        ->orWhere('model', 'like', $like);
                    if ($role === 'admin') {
                        $query->orWhereHas('owner', fn ($o) => $o
                            ->where('name', 'like', $like)
                            ->orWhere('contact_no', 'like', $like));
                    }
                });

            if ($role === 'corporate') {
                $vehicleQuery->whereIn('user_id', $companyUserIds);
            } elseif ($role === 'individual') {
                $vehicleQuery->where('user_id', $user->id);
            }

            $vehiclePrefix = match ($role) {
                'corporate' => '/client',
                'individual' => '/customer',
                default => '/admin',
            };

            $vehicles = $vehicleQuery->limit(5)->get()->map(function (Vehicle $v) use ($vehiclePrefix) {
                $ownerLabel = $v->owner?->company?->name ?? $v->owner?->name ?? 'Unassigned';

                return [
                    'id' => $v->id,
                    'title' => $v->plate_number,
                    'subtitle' => trim("{$v->brand} {$v->model} ({$v->year}) • {$ownerLabel}"),
                    'badge' => $v->isFleet() ? 'Fleet' : 'Private',
                    'badge_tone' => $v->isFleet() ? 'amber' : 'emerald',
                    'url' => "{$vehiclePrefix}/vehicles/{$v->id}",
                ];
            })->values()->all();
        }

        // 2. Job Cards (admin, coordinator, staff)
        $jobCards = [];
        if (in_array($role, ['admin', 'coordinator', 'staff'], true)) {
            $jobPrefix = "/{$role}";
            $jobCards = JobCard::with(['vehicle', 'staff', 'appointment.user'])
                ->where(function ($query) use ($like, $numericId) {
                    if ($numericId !== null) {
                        $query->where('id', $numericId);
                    }
                    $query->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', $like))
                        ->orWhereHas('staff', fn ($s) => $s->where('name', 'like', $like))
                        ->orWhereHas('appointment', fn ($a) => $a
                            ->where('walkin_name', 'like', $like)
                            ->orWhere('walkin_contact', 'like', $like));
                })
                ->latest()
                ->limit(5)
                ->get()
                ->map(function (JobCard $jc) use ($jobPrefix) {
                    $plate = $jc->vehicle?->plate_number ?? '—';
                    $tech = $jc->staff?->name ?? 'Unassigned';
                    $stageLabel = ucfirst(str_replace('_', ' ', $jc->current_stage));

                    return [
                        'id' => $jc->id,
                        'title' => "Job #{$jc->id} • {$plate}",
                        'subtitle' => trim(($jc->vehicle?->brand ?? '').' '.($jc->vehicle?->model ?? '')." • Tech: {$tech}"),
                        'badge' => $stageLabel,
                        'badge_tone' => $jc->current_stage === 'completed' ? 'emerald' : ($jc->current_stage === 'waiting_parts' ? 'rose' : ($jc->current_stage === 'awaiting_approval' ? 'amber' : 'blue')),
                        'url' => "{$jobPrefix}/job-cards/{$jc->id}",
                    ];
                })
                ->values()
                ->all();
        }

        // 3. Appointments (admin, coordinator, corporate, individual)
        $appointments = [];
        if (in_array($role, ['admin', 'coordinator', 'corporate', 'individual'], true)) {
            $apptQuery = Appointment::with(['vehicle', 'user'])
                ->where(function ($query) use ($like, $role) {
                    $query->where('service_type', 'like', $like)
                        ->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', $like));
                    if (in_array($role, ['admin', 'coordinator'], true)) {
                        $query->orWhere('walkin_name', 'like', $like)
                            ->orWhere('walkin_contact', 'like', $like)
                            ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
                    }
                });

            if ($role === 'corporate') {
                $apptQuery->whereIn('user_id', $companyUserIds);
            } elseif ($role === 'individual') {
                $apptQuery->where('user_id', $user->id);
            }

            $apptPrefix = match ($role) {
                'corporate' => '/client',
                'individual' => '/customer',
                default => "/{$role}",
            };

            $appointments = $apptQuery->latest('date')->limit(5)->get()->map(function (Appointment $a) use ($apptPrefix) {
                $plate = $a->vehicle?->plate_number ?? '—';
                $who = $a->is_walkin ? ($a->walkin_name ?? 'Walk-in') : ($a->user?->name ?? 'Customer');

                return [
                    'id' => $a->id,
                    'title' => "{$plate} • {$a->service_type}",
                    'subtitle' => "{$a->date} {$a->time} • {$who}",
                    'badge' => ucfirst($a->status),
                    'badge_tone' => $a->status === 'completed' ? 'emerald' : ($a->status === 'cancelled' ? 'rose' : 'amber'),
                    'url' => "{$apptPrefix}/appointments/{$a->id}",
                ];
            })->values()->all();
        }

        // 4. Invoices (all 5 roles, scoped to owner/company for customers)
        $invoiceQuery = Invoice::with(['jobCard.vehicle'])
            ->where(function ($query) use ($like) {
                $query->where('invoice_number', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhereHas('jobCard.vehicle', fn ($v) => $v->where('plate_number', 'like', $like));
            });

        if ($role === 'corporate') {
            $invoiceQuery->whereHas('jobCard.vehicle', fn ($v) => $v->whereIn('user_id', $companyUserIds));
        } elseif ($role === 'individual') {
            $invoiceQuery->whereHas('jobCard.vehicle', fn ($v) => $v->where('user_id', $user->id));
        }

        $invoicePrefix = match ($role) {
            'corporate' => '/client',
            'individual' => '/customer',
            default => "/{$role}",
        };

        $invoices = $invoiceQuery->latest()->limit(5)->get()->map(function (Invoice $inv) use ($invoicePrefix) {
            $plate = $inv->jobCard?->vehicle?->plate_number ?? '—';

            return [
                'id' => $inv->id,
                'title' => "{$inv->invoice_number} • {$plate}",
                'subtitle' => "{$inv->customer_name} • RM ".number_format((float) $inv->total, 2),
                'badge' => ucfirst($inv->status),
                'badge_tone' => $inv->status === 'paid' ? 'emerald' : ($inv->status === 'partial' ? 'amber' : 'rose'),
                'url' => "{$invoicePrefix}/invoices/{$inv->id}",
            ];
        })->values()->all();

        return response()->json([
            'query' => $q,
            'vehicles' => $vehicles,
            'job_cards' => $jobCards,
            'appointments' => $appointments,
            'invoices' => $invoices,
        ]);
    }
}
