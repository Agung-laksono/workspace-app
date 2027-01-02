<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover" />
<meta name="csrf-token" content="{{ csrf_token() }}" />

@php
    $allowIndexing = \Illuminate\Support\Facades\Cache::rememberForever('setting_seo_allow_indexing', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return false;
        $val = \App\Models\Setting::where('key', 'seo_allow_indexing')->value('value');
        return $val === null ? false : (bool) $val;
    });
@endphp
@if($allowIndexing)
    <meta name="robots" content="index, follow">
@else
    <meta name="robots" content="noindex, nofollow, noarchive, nosnippet">
@endif

@php
    $appName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Workspace App');
        return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Workspace App');
    });
@endphp

<title>{{ filled($title ?? null) ? $title.' - '.$appName : $appName }}</title>

@php
    $pwaIconPath = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
        return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
    });
    $appIconUrl = $pwaIconPath ? '/storage/' . ltrim($pwaIconPath, '/') : null;
@endphp

@if($appIconUrl)
    <link id="app-favicon" rel="icon" href="{{ $appIconUrl }}">
@else
    <link id="app-favicon" rel="icon" href="/favicon.ico" sizes="any">
@endif
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

<link rel="manifest" href="{{ route('pwa.manifest') }}" crossorigin="use-credentials">
@php
    $themeColors = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_theme_colors', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return ['light' => '#ffffff', 'dark' => '#18181b'];
        return [
            'light' => \App\Models\Setting::where('key', 'pwa_theme_color_light')->value('value') ?? '#ffffff',
            'dark'  => \App\Models\Setting::where('key', 'pwa_theme_color_dark')->value('value') ?? '#18181b'
        ];
    });
@endphp
<meta name="theme-color" id="meta-theme-color" content="{{ $themeColors['light'] }}">
<script>
    (function() {
        const lightColor = '{{ $themeColors['light'] }}';
        const darkColor = '{{ $themeColors['dark'] }}';

        function updateThemeColor() {
            const isDark = document.documentElement.classList.contains('dark');
            const meta = document.getElementById('meta-theme-color');
            if (meta) meta.setAttribute('content', isDark ? darkColor : lightColor);
        }

        document.addEventListener('DOMContentLoaded', updateThemeColor);
        const observer = new MutationObserver(updateThemeColor);
        observer.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        updateThemeColor();
    })();
</script>
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="{{ $appName }}">

<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance

@php
    $loginPalette = \App\Services\ThemeService::activeLoginPalette();
@endphp
<style id="login-accent-theme">
    :root {
        --login-accent: {{ $loginPalette['light'] }};
        --login-accent-hover: {{ $loginPalette['hover'] }};
        --login-accent-foreground: {{ $loginPalette['foreground_light'] }};
    }
    .dark {
        --login-accent: {{ $loginPalette['dark'] }};
        --login-accent-hover: {{ $loginPalette['hover'] }};
        --login-accent-foreground: {{ $loginPalette['foreground_dark'] }};
    }
</style>

<link rel="stylesheet" href="/vendor/tinymce/skins/ui/oxide/skin.min.css">
<link rel="stylesheet" href="/vendor/tinymce/skins/ui/oxide-dark/skin.min.css">
<link rel="stylesheet" href="/vendor/tinymce/skins/ui/oxide/content.min.css">

@if(!empty(config('beams.instance_id')))
<script src="https://js.pusher.com/beams/1.0/push-notifications-cdn.js"></script>
<script>
(function() {
    const BEAMS_INSTANCE_ID = '{{ config("beams.instance_id") }}';
    const CURRENT_USER_ID = @auth 'user-{{ auth()->id() }}' @else null @endauth;

    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !BEAMS_INSTANCE_ID) {
        return;
    }

    async function syncBeams() {
        try {
            const swReg = (await navigator.serviceWorker.getRegistration('/'))
                || (await navigator.serviceWorker.register('/sw.js', { scope: '/' }));
            await navigator.serviceWorker.ready;

            const beamsClient = new PusherPushNotifications.Client({
                instanceId: BEAMS_INSTANCE_ID,
                serviceWorkerRegistration: swReg,
            });

            const previousUserId = localStorage.getItem('beams_user_id');

            if (!CURRENT_USER_ID) {
                if (previousUserId) {
                    await beamsClient.clearAllState().catch(() => {});
                    localStorage.removeItem('beams_user_id');
                }
                return;
            }

            if (previousUserId && previousUserId !== CURRENT_USER_ID) {
                await beamsClient.clearAllState().catch(() => {});
            }

            const tokenProvider = new PusherPushNotifications.TokenProvider({
                url: '{{ route('beams.auth') }}',
            });

            await beamsClient.start();
            await beamsClient.setUserId(CURRENT_USER_ID, tokenProvider);
            await beamsClient.addDeviceInterest('all-users');
            localStorage.setItem('beams_user_id', CURRENT_USER_ID);
        } catch (err) {
            console.warn('[Beams] Registration failed:', err);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncBeams);
    } else {
        syncBeams();
    }
})();
</script>
@endif

@php
    $enablePusherSound = \Illuminate\Support\Facades\Cache::rememberForever('setting_enable_pusher_sound', function () {
        if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return '1';
        return \App\Models\Setting::where('key', 'enable_pusher_sound')->value('value') ?? '1';
    });
@endphp

<script>
    window.PUSHER_CONFIG = {
        key: '{{ config('broadcasting.connections.pusher.key') }}',
        cluster: '{{ config('broadcasting.connections.pusher.options.cluster') }}',
    };
    window.ENABLE_PUSHER_SOUND = {{ $enablePusherSound === '0' ? 'false' : 'true' }};

    window.playNotificationSound = function() {
        if (window.ENABLE_PUSHER_SOUND === false || window.ENABLE_PUSHER_SOUND === '0' || window.ENABLE_PUSHER_SOUND === 0) {
            return;
        }
        if (localStorage.getItem('pusher_sound_enabled') === 'false') {
            return;
        }

        let audio = new Audio('/notification.mp3');
        audio.volume = 0.6;
        audio.play().catch(() => {});
    };
</script>
