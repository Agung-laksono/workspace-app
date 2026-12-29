<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Objective extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'owner_id',
        'title',
        'description',
        'period',
        'year',
        'status',
        'start_date',
        'end_date',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'year' => 'integer',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function keyResults()
    {
        return $this->hasMany(KeyResult::class);
    }

    public function getProgressAttribute(): float
    {
        $krs = $this->keyResults;
        if ($krs->isEmpty()) {
            return 0;
        }

        return round($krs->sum(fn ($kr) => $kr->progress) / $krs->count(), 1);
    }

    public function getStatusColorAttribute(): string
    {
        return match ($this->status) {
            'achieved' => 'green',
            'on_track' => 'blue',
            'at_risk' => 'yellow',
            'failed' => 'red',
            default => 'zinc',
        };
    }

    public function syncAutoStatus(): void
    {
        if (in_array($this->status, ['achieved', 'failed'])) {
            return;
        }

        $progress = $this->getProgressAttribute();

        $autoStatus = match (true) {
            $progress >= 100 => 'achieved',
            $progress >= 70 => 'on_track',
            $progress >= 30 => 'at_risk',
            default => 'draft',
        };

        if ($this->status !== $autoStatus) {
            $this->updateQuietly(['status' => $autoStatus]);
        }
    }
}
