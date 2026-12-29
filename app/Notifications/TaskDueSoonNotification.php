<?php

namespace App\Notifications;

use App\Models\Task;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class TaskDueSoonNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Task $task,
        public string $urgencyLabel
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $dueText = $this->task->due_date?->format('d M Y') ?? '-';

        return [
            'type' => 'task_due_soon',
            'title' => "Pengingat Deadline ({$this->urgencyLabel})",
            'message' => "Task \"{$this->task->title}\" memiliki tenggat waktu {$dueText}.",
            'workspace_id' => $this->task->workspace_id,
            'task_id' => $this->task->id,
            'url' => route('workspaces.show', ['workspace' => $this->task->workspace_id, 'task' => $this->task->id], false),
        ];
    }
}
