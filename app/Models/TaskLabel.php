<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskLabel extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'name',
        'color',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function tasks()
    {
        return $this->belongsToMany(Task::class, 'task_label');
    }

    public function scopeForWorkspace($query, ?int $workspaceId)
    {
        if (! $workspaceId) {
            return $query->whereNull('workspace_id');
        }

        return $query->where(function ($q) use ($workspaceId) {
            $q->where('workspace_id', $workspaceId)
                ->orWhereNull('workspace_id');
        });
    }

    public static function resolveHexColor(?string $color): string
    {
        $raw = strtolower(trim((string) $color));
        $namedMap = [
            'slate' => '#64748b',
            'gray' => '#6b7280',
            'zinc' => '#71717a',
            'red' => '#ef4444',
            'orange' => '#f97316',
            'amber' => '#f59e0b',
            'yellow' => '#eab308',
            'green' => '#22c55e',
            'emerald' => '#10b981',
            'teal' => '#14b8a6',
            'cyan' => '#06b6d4',
            'blue' => '#3b82f6',
            'indigo' => '#6366f1',
            'violet' => '#8b5cf6',
            'purple' => '#a855f7',
            'pink' => '#ec4899',
            'rose' => '#f43f5e',
        ];

        if (isset($namedMap[$raw])) {
            return $namedMap[$raw];
        }

        if (\App\Support\ImageUploadHelper::isValidHexColor($raw)) {
            return $raw;
        }

        return '#6366f1';
    }
}
