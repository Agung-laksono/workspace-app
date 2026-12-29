<?php

use App\Models\Workspace;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('workspace.{workspaceId}', function ($user, $workspaceId) {
    $workspace = Workspace::find($workspaceId);
    if (! $workspace) {
        return false;
    }

    if ((int) $workspace->owner_id === (int) $user->id || $user->hasRole(['Manager', 'Super Admin'])) {
        return true;
    }

    return $workspace->users()->where('user_id', $user->id)->exists();
});
