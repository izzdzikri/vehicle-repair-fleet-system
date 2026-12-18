<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class JobType extends Model
{
    private const CACHE_KEY_ALL = 'job_types.all';

    protected $fillable = [
        'name', 'category', 'estimated_minutes', 'base_price', 'description',
        'interval_km', 'interval_months',
    ];

    protected static function booted(): void
    {
        $clear = static fn () => Cache::forget(self::CACHE_KEY_ALL);
        static::saved($clear);
        static::deleted($clear);
    }

    /**
     * Cache static workshop service definitions & base rates for 10 minutes.
     * Stores raw attribute arrays so cache unserialization works cleanly across all cache drivers.
     */
    public static function cachedAll(): Collection
    {
        $rows = Cache::remember(self::CACHE_KEY_ALL, 600, function () {
            return self::orderBy('category')
                ->orderBy('name')
                ->get(['id', 'name', 'category', 'estimated_minutes', 'base_price', 'description', 'interval_km', 'interval_months'])
                ->map(fn (self $jt) => $jt->getAttributes())
                ->all();
        });

        return self::hydrate($rows);
    }

    /**
     * Interval-tracked job types derived from the static cached reference list,
     * sorted by id to preserve pre-cache query ordering for prediction telemetry.
     */
    public static function cachedIntervals(): Collection
    {
        return self::cachedAll()
            ->filter(fn (self $jt) => $jt->isIntervalTracked())
            ->sortBy('id')
            ->values();
    }

    public function jobCards()
    {
        return $this->hasMany(JobCard::class);
    }

    public function getEstimatedTimeAttribute(): string
    {
        $hours = intdiv($this->estimated_minutes, 60);
        $minutes = $this->estimated_minutes % 60;
        if ($hours > 0 && $minutes > 0) {
            return "{$hours}h {$minutes}m";
        }
        if ($hours > 0) {
            return "{$hours}h";
        }

        return "{$minutes}m";
    }

    /**
     * Whether this job type has enough schedule data (km and/or time
     * interval) for MaintenancePredictionService to project a next-due
     * date for it. Wear/fault-triggered services (brakes, battery,
     * diagnostics) intentionally have neither set.
     */
    public function isIntervalTracked(): bool
    {
        return $this->interval_km !== null || $this->interval_months !== null;
    }

    public function getIntervalLabelAttribute(): string
    {
        if (! $this->isIntervalTracked()) {
            return '—';
        }
        $parts = [];
        if ($this->interval_km) {
            $parts[] = number_format($this->interval_km).' km';
        }
        if ($this->interval_months) {
            $parts[] = $this->interval_months.' mo';
        }

        return implode(' / ', $parts);
    }
}
