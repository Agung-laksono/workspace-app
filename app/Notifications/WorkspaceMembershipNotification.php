<?php

namespace App\Notifications;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class WorkspaceMembershipNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Workspace $workspace,
        public User $actor,
        public string $role,
        public bool $isNewMember = true
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $title = $this->isNewMember ? 'Ditambahkan ke Workspace' : 'Peran Workspace Diperbarui';
        $message = $this->isNewMember
            ? "{$this->actor->name} menambahkan Anda ke workspace \"{$this->workspace->name}\" sebagai {$this->role}."
            : "{$this->actor->name} mengubah peran Anda di workspace \"{$this->workspace->name}\" menjadi {$this->role}.";

        return [
            'type' => 'workspace_membership',
            'title' => $title,
            'message' => $message,
            'workspace_id' => $this->workspace->id,
            'url' => route('workspaces.show', ['workspace' => $this->workspace->id], false),
            'actor_name' => $this->actor->name,
        ];
    }
}
