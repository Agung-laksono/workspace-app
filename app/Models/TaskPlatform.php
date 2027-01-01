<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskPlatform extends Model
{
    use HasFactory;

    public const DEFAULT_NAMES = [
        'Instagram Reels',
        'TikTok',
        'YouTube',
        'Facebook Ads',
        'Email Marketing',
        'Website',
    ];

    protected $fillable = [
        'workspace_id',
        'name',
    ];

    public function workspace()
    {
        return $this->belongsTo(Workspace::class);
    }

    public function scopeForWorkspace($query, ?int $workspaceId)
    {
        if (! $workspaceId) {
            return $query->whereNull('workspace_id');
        }

        return $query->where('workspace_id', $workspaceId)->orderBy('name');
    }

    public static function seedDefaultsForWorkspace(int $workspaceId): void
    {
        if (static::where('workspace_id', $workspaceId)->exists()) {
            return;
        }

        $now = now();
        $rows = array_map(fn (string $name) => [
            'workspace_id' => $workspaceId,
            'name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ], self::DEFAULT_NAMES);

        static::insert($rows);
    }
}
