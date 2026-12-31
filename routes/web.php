<?php

use App\Http\Controllers\MediaController;
use App\Livewire\Dashboard;
use App\Livewire\Workspace\BoardList;
use App\Models\Setting;
use App\Services\BackupService;
use App\Services\BeamsService;
use App\Services\PwaIconService;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('workspaces.index')
        : redirect()->route('login');
})->name('home');

Route::get('/manifest.json', function () {
    $get = fn ($key, $default) => Setting::get($key, $default);

    $iconPath = $get('pwa_icon', null);
    $bgColor = $get('pwa_theme_color_light', '#ffffff') ?: '#ffffff';

    $manifest = [
        'name' => $get('pwa_name', 'Workspace App'),
        'short_name' => $get('pwa_short_name', 'Workspace'),
        'description' => $get('pwa_description', 'Aplikasi Manajemen Workspace, Kanban, OKR & KPI'),
        'id' => '/',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'display_override' => ['window-controls-overlay', 'standalone', 'minimal-ui'],
        'background_color' => $bgColor,
        'theme_color' => $bgColor,
        'orientation' => 'any',
        'icons' => PwaIconService::manifestIcons($iconPath, $bgColor),
    ];

    return response()->json($manifest)
        ->header('Content-Type', 'application/manifest+json; charset=UTF-8')
        ->header('Cache-Control', 'public, max-age=3600');
})->name('pwa.manifest');

Route::get('/robots.txt', function () {
    $robotsFile = public_path('robots.txt');
    if (file_exists($robotsFile)) {
        return response(file_get_contents($robotsFile), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    $allowIndexing = (bool) Setting::get('seo_allow_indexing', false);
    $blockAi = (bool) Setting::get('seo_block_ai_crawlers', true);

    if (! $allowIndexing) {
        $content = "# Robots.txt\nUser-agent: *\nDisallow: /\n";
    } elseif ($blockAi) {
        $content = "# Robots.txt\nUser-agent: Googlebot\nAllow: /\n\nUser-agent: Bingbot\nAllow: /\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
    } else {
        $content = "# Robots.txt\nUser-agent: *\nDisallow:\n";
    }

    return response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
});

Route::middleware(['auth'])->group(function () {
    Route::middleware(['can:workspace.view'])->group(function () {
        Route::get('/dashboard', Dashboard::class)->name('dashboard');
        Route::get('/workspaces', BoardList::class)->name('workspaces.index');
        Volt::route('/workspaces/{workspace}', 'workspace.board-kanban')->name('workspaces.show');
    });
    Volt::route('/notifications', 'notifications.index')->name('notifications.index');

    Route::get('/beams/auth', function () {
        $beams = new BeamsService;

        return response()->json($beams->generateToken(auth()->id()));
    })->name('beams.auth');

    Route::get('/media/list', [MediaController::class, 'list'])->name('media.list');
    Route::post('/media/upload', [MediaController::class, 'upload'])->name('media.upload');
    Route::delete('/media/delete', [MediaController::class, 'delete'])->name('media.delete');

    Route::get('/settings', function () {
        if (auth()->user()->can('profile.view')) {
            return redirect()->route('profile.edit');
        }

        return redirect()->route('security.edit');
    })->name('settings.index');

    Route::middleware('can:profile.view')->group(function () {
        Route::livewire('/settings/profile', 'pages::settings.profile')->name('profile.edit');
    });

    Route::livewire('/settings/security', 'pages::settings.security')->name('security.edit');
    Route::livewire('/settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    Route::middleware(['can:users.view'])->group(function () {
        Volt::route('/settings/users', 'settings.users')->name('settings.users');
    });

    Route::middleware(['role_or_permission:Super Admin|settings.integrations.manage'])->group(function () {
        Volt::route('/settings/integrations', 'settings.integrations')->name('settings.integrations');
    });

    Route::middleware(['role_or_permission:Super Admin|settings.pwa.manage'])->group(function () {
        Volt::route('/settings/pwa', 'settings.pwa')->name('settings.pwa');
    });

    Route::middleware(['role:Super Admin'])->group(function () {
        Volt::route('/settings/backup', 'settings.backup')->name('settings.backup');
        Volt::route('/settings/update', 'settings.update')->name('settings.update');
        Route::get('/settings/backup/download/{filename}', function (string $filename, BackupService $backupService) {
            abort_unless(auth()->user()?->hasRole('Super Admin'), 403);
            $path = $backupService->resolveBackupPath($filename);
            abort_unless($path !== null, 404);

            return response()->download($path, $filename, [
                'Content-Type' => 'application/zip',
            ]);
        })->where('filename', '[a-zA-Z0-9_-]+\.zip')->name('settings.backup.download');
    });
});
