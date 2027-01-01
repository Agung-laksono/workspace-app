<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'workspace_id',
        'workspace_column_id',
        'position',
        'platform',
        'budget',
        'estimated_minutes',
        'cover_image_path',
        'priority',
        'start_date',
        'due_date',
        'completed_at',
        'last_significant_update_at',
    ];

    protected $casts = [
        'estimated_minutes' => 'integer',
        'start_date' => 'date',
        'due_date' => 'date',
        'completed_at' => 'datetime',
        'last_significant_update_at' => 'datetime',
    ];

    public static function normalizePriority(?string $priority): string
    {
        return match ($priority) {
            'critical', 'high', 'normal', 'low' => $priority,
            'medium', null, '' => 'normal',
            default => 'normal',
        };
    }

    /**
     * Parse comma-separated platform names into a clean list of unique non-default entries.
     *
     * @return array<int, string>
     */
    public static function parsePlatforms(?string $platform): array
    {
        if ($platform === null || trim($platform) === '') {
            return [];
        }

        $items = [];
        $seen = [];
        foreach (explode(',', $platform) as $part) {
            $trimmed = trim($part);
            if ($trimmed === '' || strcasecmp($trimmed, 'General') === 0) {
                continue;
            }
            $key = mb_strtolower($trimmed);
            if (! isset($seen[$key])) {
                $seen[$key] = true;
                $items[] = $trimmed;
            }
        }

        return $items;
    }

    /**
     * Format a list of platform names into a stored comma-separated string.
     *
     * @param  array<int, string>  $platforms
     */
    public static function formatPlatforms(array $platforms): ?string
    {
        $clean = static::parsePlatforms(implode(', ', $platforms));

        return empty($clean) ? null : implode(', ', $clean);
    }

    public function recalculateLinkedKeyResults(): void
    {
        $this->load('keyResults.objective');
        foreach ($this->keyResults as $kr) {
            $kr->recalculate();
            $kr->objective?->syncAutoStatus();
        }
    }

    public function isDone(): bool
    {
        if ($this->completed_at !== null) {
            return true;
        }

        return ($this->workspaceColumn?->type ?? null) === 'done';
    }

    public function labels()
    {
        return $this->belongsToMany(TaskLabel::class, 'task_label');
    }

    public function subtasks()
    {
        return $this->hasMany(TaskSubtask::class);
    }

    public function comments()
    {
        return $this->hasMany(TaskComment::class);
    }

    public function attachments()
    {
        return $this->hasMany(TaskAttachment::class);
    }

    public function urls()
    {
        return $this->hasMany(TaskUrl::class);
    }

    public function activities()
    {
        return $this->hasMany(TaskActivity::class);
    }

    public function timeLogs()
    {
        return $this->hasMany(TaskTimeLog::class);
    }

    public function assignees()
    {
        return $this->belongsToMany(User::class, 'task_assignee');
    }

    public function userReads()
    {
        return $this->belongsToMany(User::class, 'task_user_reads')->withPivot('last_read_at');
    }

    public function linkedFrom()
    {
        return $this->hasMany(TaskLink::class, 'to_project_id');
    }

    public function linkedTo()
    {
        return $this->hasMany(TaskLink::class, 'from_project_id');
    }

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function workspaceColumn()
    {
        return $this->belongsTo(WorkspaceColumn::class);
    }

    public function keyResults()
    {
        return $this->belongsToMany(KeyResult::class, 'key_result_task')
            ->withPivot('contribution')
            ->withTimestamps();
    }
}
