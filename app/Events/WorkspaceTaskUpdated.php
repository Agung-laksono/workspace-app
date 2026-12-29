<?php

namespace App\Events;

use Illuminate\Broadcasting\Broadcasters\PusherBroadcaster;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class WorkspaceTaskUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public int $workspaceId;
    public string $action;
    public array $payload;

    public function __construct(int $workspaceId, string $action = 'updated', array $payload = [])
    {
        $this->workspaceId = $workspaceId;
        $this->action = $action;
        $this->payload = $payload;
    }

    public static function hasOtherSubscribers(int $workspaceId): bool
    {
        $cacheKey = "workspace_channel_occupied_{$workspaceId}";

        return Cache::remember($cacheKey, 5, function () use ($workspaceId) {
            try {
                /** @var BroadcastManager $broadcastManager */
                $broadcastManager = app(BroadcastManager::class);
                /** @var PusherBroadcaster $broadcaster */
                $broadcaster = $broadcastManager->driver('pusher');
                $pusher = $broadcaster->getPusher();
                $info = $pusher->getChannelInfo('private-workspace.'.$workspaceId, ['info' => 'subscription_count']);
                $count = $info->subscription_count ?? 0;

                return $count > 0;
            } catch (\Exception $e) {
                Log::debug('WorkspaceTaskUpdated: could not check subscriber count: '.$e->getMessage());

                return true;
            }
        });
    }

    public static function safeDispatch(int $workspaceId, string $action = 'updated', array $payload = []): void
    {
        try {
            if (config('broadcasting.default') !== 'pusher') {
                return;
            }

            if (app()->isProduction() && ! static::hasOtherSubscribers($workspaceId)) {
                return;
            }

            broadcast(new static($workspaceId, $action, $payload))->toOthers();
        } catch (\Exception $e) {
            Log::warning('WorkspaceTaskUpdated Broadcast failed: '.$e->getMessage());
        }
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('workspace.'.$this->workspaceId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'WorkspaceTaskUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'workspace_id' => $this->workspaceId,
            'action' => $this->action,
            'timestamp' => now()->timestamp,
            'data' => $this->payload,
        ];
    }
}
