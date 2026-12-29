<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TaskAssignedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Task $task,
        public User $actor
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $workspaceName = $this->task->workspace?->name ?? 'Workspace';

        return [
            'type' => 'task_assigned',
            'title' => 'Anda ditugaskan ke Task',
            'message' => "{$this->actor->name} menugaskan Anda pada \"{$this->task->title}\" di {$workspaceName}.",
            'workspace_id' => $this->task->workspace_id,
            'task_id' => $this->task->id,
            'url' => route('workspaces.show', ['workspace' => $this->task->workspace_id, 'task' => $this->task->id], false),
            'actor_name' => $this->actor->name,
        ];
    }
}
