<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class TaskCommentedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Task $task,
        public User $actor,
        public string $preview = '',
        public bool $isReply = false
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $snippet = Str::limit(trim(strip_tags($this->preview)), 80);
        $verb = $this->isReply ? 'membalas komentar Anda' : 'mengomentari task';

        return [
            'type' => 'task_commented',
            'title' => $this->isReply ? 'Balasan Komentar Baru' : 'Komentar Task Baru',
            'message' => "{$this->actor->name} {$verb} di \"{$this->task->title}\"" . ($snippet ? ": \"{$snippet}\"" : '.'),
            'workspace_id' => $this->task->workspace_id,
            'task_id' => $this->task->id,
            'url' => route('workspaces.show', ['workspace' => $this->task->workspace_id, 'task' => $this->task->id], false),
            'actor_name' => $this->actor->name,
        ];
    }
}
