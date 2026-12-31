<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Current Application Version
    |--------------------------------------------------------------------------
    */
    'version' => env('APP_VERSION', '1.0.0'),

    /*
    |--------------------------------------------------------------------------
    | GitHub Repository Settings
    |--------------------------------------------------------------------------
    */
    'github_repo' => env('GITHUB_UPDATE_REPO', 'Agung-laksono/workspace-app'),
    'github_branch' => env('GITHUB_UPDATE_BRANCH', 'main'),
    'source_mode' => env('GITHUB_UPDATE_MODE', 'auto'), // auto | releases | branch
    'github_token' => env('GITHUB_UPDATE_TOKEN'),
    'timeout' => (int) env('GITHUB_UPDATE_TIMEOUT', 120),

    /*
    |--------------------------------------------------------------------------
    | Allowed Download Hosts (SSRF Protection)
    |--------------------------------------------------------------------------
    */
    'allowed_download_hosts' => [
        'api.github.com',
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
    ],

    /*
    |--------------------------------------------------------------------------
    | Protected Paths (Never Overwritten or Deleted During Update)
    |--------------------------------------------------------------------------
    */
    'protected_paths' => [
        '.env',
        '.env.local',
        '.env.production',
        '.env.staging',
        '.env.testing',
        '.env.backup',
        '.git',
        'storage',
        'vendor',
        'node_modules',
        'public/storage',
        'public/hot',
        'public/robots.txt',
        'public/apple-touch-icon.png',
        'database/database.sqlite',
    ],
];
