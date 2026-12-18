<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'registration_no', 'address',
        'phone', 'email', 'person_in_charge', 'status',
    ];

    public function representatives()
    {
        return $this->hasMany(User::class);
    }

    public function vehicles()
    {
        return $this->hasManyThrough(Vehicle::class, User::class);
    }

    /**
     * Count active corporate PIC accounts belonging to this company.
     *
     * @return array{primary: int, secondary: int, total: int}
     */
    public function countPicRoles(): array
    {
        $base = User::where('company_id', $this->id)
            ->where('role', 'corporate')
            ->where('status', 'active');

        $primary = (clone $base)->where('pic_role', 'primary')->count();
        $secondary = (clone $base)->where('pic_role', 'secondary')->count();
        $total = (clone $base)->count();

        return [
            'primary' => $primary,
            'secondary' => $secondary,
            'total' => $total,
        ];
    }

    /**
     * Return a human-readable error if adding a PIC with $picRole would exceed
     * this company's limits (Primary <= 2, Secondary <= 10, total <= 12).
     */
    public function picLimitViolation(string $picRole, string $prefix = 'Cannot approve — '): ?string
    {
        $counts = $this->countPicRoles();

        if ($counts['total'] >= 12) {
            return $prefix.'company already has 12 PICs.';
        }
        if ($picRole === 'primary' && $counts['primary'] >= 2) {
            return $prefix.'already has 2 Primary PICs.';
        }
        if ($picRole === 'secondary' && $counts['secondary'] >= 10) {
            return $prefix.'already has 10 Secondary (Viewer) PICs.';
        }

        return null;
    }
}
