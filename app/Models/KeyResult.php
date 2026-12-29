<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class KeyResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'objective_id',
        'owner_id',
        'title',
        'description',
        'type',
        'start_value',
        'target_value',
        'current_value',
        'unit',
    ];

    protected $casts = [
        'start_value' => 'float',
        'target_value' => 'float',
        'current_value' => 'float',
    ];

    public function objective()
    {
        return $this->belongsTo(Objective::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function tasks()
    {
        return $this->belongsToMany(Task::class, 'key_result_task')
            ->withPivot('contribution')
            ->withTimestamps();
    }

    public function kpis()
    {
        return $this->hasMany(Kpi::class);
    }

    public function getProgressAttribute(): float
    {
        $range = $this->target_value - $this->start_value;
        if ($range == 0) {
            return 0;
        }

        $current = $this->current_value - $this->start_value;

        return round(min(max($current / $range * 100, 0), 100), 1);
    }

    public function recalculate(): void
    {
        if ($this->type === 'boolean') {
            return;
        }

        $completedTasks = $this->tasks()
            ->where(function ($q) {
                $q->whereNotNull('completed_at')
                    ->orWhereHas('workspaceColumn', fn ($cq) => $cq->where('type', 'done'));
            })
            ->withPivot('contribution')
            ->get();

        $total = $completedTasks->sum(fn ($t) => $t->pivot->contribution);
        $this->update(['current_value' => $this->start_value + $total]);
    }
}
