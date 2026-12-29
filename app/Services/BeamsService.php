<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Pusher\PushNotifications\PushNotifications;

class BeamsService
{
    protected ?PushNotifications $beams = null;

    public function __construct()
    {
        $instanceId = config('beams.instance_id');
        $secretKey = config('beams.secret_key');

        if (! empty($instanceId) && ! empty($secretKey)) {
            $this->beams = new PushNotifications([
                'instanceId' => $instanceId,
                'secretKey' => $secretKey,
            ]);
        }
    }

    public function isConfigured(): bool
    {
        return $this->beams !== null;
    }

    public function sendToAll(string $title, string $body, array $data = [], string $url = '/', ?string $image = null): bool
    {
        return $this->publish(['all-users'], $title, $body, $data, $url, $image);
    }

    public function sendToUser(int $userId, string $title, string $body, array $data = [], string $url = '/', ?string $image = null): bool
    {
        if (! $this->beams) {
            return false;
        }

        try {
            $this->beams->publishToUsers(['user-'.$userId], $this->buildPayload($title, $body, $data, $url, $image));

            return true;
        } catch (\Exception $e) {
            Log::error('[Beams] Gagal mengirim notifikasi user: '.$e->getMessage(), [
                'user_id' => $userId,
                'title' => $title,
            ]);

            return false;
        }
    }

    public function sendToRole(string $role, string $title, string $body, array $data = [], string $url = '/', ?string $image = null): bool
    {
        $interest = 'role-'.strtolower(str_replace(' ', '-', $role));

        return $this->publish([$interest], $title, $body, $data, $url, $image);
    }

    protected function publish(array $interests, string $title, string $body, array $data, string $url, ?string $image = null): bool
    {
        if (! $this->beams) {
            return false;
        }

        try {
            $this->beams->publishToInterests($interests, $this->buildPayload($title, $body, $data, $url, $image));

            return true;
        } catch (\Exception $e) {
            Log::error('[Beams] Gagal mengirim notifikasi: '.$e->getMessage(), [
                'interests' => $interests,
                'title' => $title,
            ]);

            return false;
        }
    }

    protected function buildPayload(string $title, string $body, array $data, string $url, ?string $image = null): array
    {
        $baseUrl = app()->runningInConsole() ? rtrim((string) config('app.url'), '/') : request()->getSchemeAndHttpHost();
        $pwaIcon = Setting::get('pwa_icon');
        $iconUrl = $pwaIcon ? $baseUrl.'/storage/'.$pwaIcon : $baseUrl.'/apple-touch-icon.png';

        $notificationData = [
            'title' => $title,
            'body' => $body,
            'icon' => $iconUrl,
            'deep_link' => $baseUrl.$url,
        ];

        if ($image) {
            $notificationData['image'] = str_starts_with($image, 'http') ? $image : $baseUrl.'/storage/'.ltrim($image, '/');
        }

        return [
            'web' => [
                'notification' => $notificationData,
                'data' => array_merge($data, ['url' => $baseUrl.$url]),
            ],
        ];
    }

    public function generateToken(int $userId): array
    {
        if (! $this->beams) {
            return [];
        }

        return $this->beams->generateToken('user-'.$userId);
    }
}
