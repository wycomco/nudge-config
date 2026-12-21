<?php

namespace App\Models;

use App\Models\Concerns\HasDataSource;
use App\Models\Concerns\RecordsAuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MajorOperatingSystem extends Model
{
    use HasDataSource;
    use HasFactory;
    use RecordsAuditLog;

    public function minorOperatingSystems()
    {
        return $this->hasMany(MinorOperatingSystem::class);
    }

    public function hardwareModels()
    {
        return $this->hasMany(HardwareModel::class);
    }

    public function configurations()
    {
        return $this->hasMany(Configuration::class);
    }

    public function getLatestMinorRelease(?int $deferralDays = 0): ?MinorOperatingSystem
    {
        return $this->minorOperatingSystems()
            ->where('release_date', '<=', now()->subDays($deferralDays))
            ->orderByDesc('release_date')
            ->first();
    }

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * Only active major versions are ever targeted. The SOFA sync creates new
     * major versions inactive until an admin approves them.
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
