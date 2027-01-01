<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Workspace extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'owner_id',
        'cover_image',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::created(function (Workspace $workspace) {
            TaskPlatform::seedDefaultsForWorkspace($workspace->id);
        });
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function columns()
    {
        return $this->hasMany(WorkspaceColumn::class)->orderBy('position');
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function labels()
    {
        return $this->hasMany(TaskLabel::class);
    }

    public function platforms()
    {
        return $this->hasMany(TaskPlatform::class)->orderBy('name');
    }

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_workspace')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function objectives()
    {
        return $this->hasMany(Objective::class)->orderByDesc('year')->orderBy('period');
    }

    public function kpis()
    {
        return $this->hasMany(Kpi::class);
    }

    public function checklistTemplates()
    {
        return $this->hasMany(ChecklistTemplate::class)->orderBy('name');
    }

    /**
     * Populate initial columns from a built-in project template.
     */
    public function applyColumnTemplate(string $template): void
    {
        if ($template === 'empty' || $this->columns()->exists()) {
            return;
        }

        if ($template === 'content') {
            $this->columns()->create(['title' => 'Ide & Backlog', 'color' => 'slate', 'position' => 0, 'type' => 'backlog']);
            $prod = $this->columns()->create(['title' => 'Produksi', 'color' => 'blue', 'position' => 1, 'type' => 'normal']);
            $this->columns()->create(['title' => 'Shooting', 'color' => 'indigo', 'position' => 0, 'type' => 'normal', 'parent_id' => $prod->id]);
            $this->columns()->create(['title' => 'Editing', 'color' => 'purple', 'position' => 1, 'type' => 'normal', 'parent_id' => $prod->id]);
            $this->columns()->create(['title' => 'Review', 'color' => 'amber', 'position' => 2, 'type' => 'review']);
            $this->columns()->create(['title' => 'Published', 'color' => 'green', 'position' => 3, 'type' => 'done']);
            $this->columns()->create(['title' => 'Arsip', 'color' => 'zinc', 'position' => 4, 'type' => 'arsip', 'is_hidden' => true]);

            return;
        }

        if ($template === 'sprint') {
            $this->columns()->create(['title' => 'Backlog', 'color' => 'slate', 'position' => 0, 'type' => 'backlog']);
            $this->columns()->create(['title' => 'Ready', 'color' => 'cyan', 'position' => 1, 'type' => 'normal']);
            $this->columns()->create(['title' => 'In Progress', 'color' => 'blue', 'position' => 2, 'type' => 'normal', 'wip_limit' => 5]);
            $this->columns()->create(['title' => 'Code Review', 'color' => 'amber', 'position' => 3, 'type' => 'review', 'wip_limit' => 3]);
            $this->columns()->create(['title' => 'Done', 'color' => 'green', 'position' => 4, 'type' => 'done']);

            return;
        }

        // Default: 'standard'
        $this->columns()->create(['title' => 'Backlog', 'color' => 'slate', 'position' => 0, 'type' => 'backlog']);
        $this->columns()->create(['title' => 'To Do', 'color' => 'blue', 'position' => 1, 'type' => 'normal']);
        $this->columns()->create(['title' => 'In Progress', 'color' => 'indigo', 'position' => 2, 'type' => 'normal']);
        $this->columns()->create(['title' => 'Review', 'color' => 'amber', 'position' => 3, 'type' => 'review']);
        $this->columns()->create(['title' => 'Done', 'color' => 'green', 'position' => 4, 'type' => 'done']);
        $this->columns()->create(['title' => 'Arsip', 'color' => 'zinc', 'position' => 5, 'type' => 'arsip', 'is_hidden' => true]);
    }
}
