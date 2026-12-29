<?php

namespace App\Services;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class WorkspaceNotificationService
{
    public static function send(object $recipient, Notification $notification): void
    {
        try {
            $recipient->notify($notification);

            $data = method_exists($notification, 'toArray') ? $notification->toArray($recipient) : [];
            $beams = new BeamsService();
            if ($beams->isConfigured() && ! empty($data['title']) && ! empty($data['message'])) {
                $beams->sendToUser(
                    (int) $recipient->id,
                    $data['title'],
                    $data['message'],
                    $data,
                    $data['url'] ?? '/notifications'
                );
            }
        } catch (\Throwable $e) {
            Log::warning('WorkspaceNotificationService failed: '.$e->getMessage());
        }
    }
}
