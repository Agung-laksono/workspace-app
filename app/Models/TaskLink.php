<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TaskLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'from_project_id',
        'to_project_id',
        'relation_type',
    ];

    public function fromProject()
    {
        return $this->belongsTo(Task::class, 'from_project_id');
    }

    public function toProject()
    {
        return $this->belongsTo(Task::class, 'to_project_id');
    }
}
