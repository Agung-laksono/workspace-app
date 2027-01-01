<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskSubtask extends Model
{
    use HasFactory;

    protected $fillable = [
        'task_id',
        'created_by',
        'parent_id',
        'position',
        'title',
        'is_completed',
        'requires_input',
        'input_value',
        'assignee_id',
        'due_date',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'requires_input' => 'boolean',
        'due_date' => 'date',
    ];

    public function project()
    {
        return $this->belongsTo(Task::class, 'task_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function parent()
    {
        return $this->belongsTo(TaskSubtask::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(TaskSubtask::class, 'parent_id')
            ->orderBy('position', 'asc')
            ->orderBy('created_at', 'asc');
    }
}
