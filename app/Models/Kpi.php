<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Kpi extends Model
{
    use HasFactory;

    protected $table = 'kpis';

    protected $fillable = [
        'workspace_id',
        'key_result_id',
        'owner_id',
        'title',
        'description',
        'formula',
        'target_value',
        'current_value',
        'unit',
        'period',
        'trend',
        'is_active',
    ];

    protected $casts = [
        'target_value' => 'float',
        'current_value' => 'float',
        'is_active' => 'boolean',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function keyResult()
    {
        return $this->belongsTo(KeyResult::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function logs()
    {
        return $this->hasMany(KpiLog::class);
    }

    public function getProgressAttribute(): float
    {
        if ($this->trend === 'down_is_better') {
            if ($this->current_value <= $this->target_value) {
                return 100.0;
            }
            if ($this->target_value <= 0 || $this->current_value <= 0) {
                return 0.0;
            }

            $progress = ($this->target_value / $this->current_value) * 100;

            return round(min(max($progress, 0), 100), 1);
        }

        if ($this->target_value <= 0) {
            return 0.0;
        }
        $progress = ($this->current_value / $this->target_value) * 100;

        return round(min(max($progress, 0), 100), 1);
    }

    public function getStatusColorAttribute(): string
    {
        $p = $this->progress;
        if ($p >= 100) {
            return 'green';
        }
        if ($p >= 70) {
            return 'blue';
        }
        if ($p >= 40) {
            return 'yellow';
        }

        return 'red';
    }
}
