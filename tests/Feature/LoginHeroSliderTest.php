<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Volt\Volt;
use Tests\TestCase;

class LoginHeroSliderTest extends TestCase
{
    use RefreshDatabase;

    private const ONE_PIXEL_PNG_BASE64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        Cache::forget('setting_login_banners');
        Cache::forget('setting_login_banner');
        Cache::forget('setting_login_slider_interval');
    }

    public function test_login_page_renders_default_animated_slides_when_no_custom_banners_exist(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('login-ken-burns-0', false)
            ->assertSee('login-ken-burns-1', false)
            ->assertSee('login-ken-burns-2', false)
            ->assertSee('aria-label="Slide 1"', false)
            ->assertSee('aria-label="Slide 2"', false)
            ->assertSee('aria-label="Slide 3"', false)
            ->assertDontSee('&copy; '.date('Y'), false);
    }

    public function test_login_page_renders_multiple_custom_banners_with_ken_burns_animation(): void
    {
        Storage::fake('public');

        $first = 'pwa/login_banner_one.png';
        $second = 'pwa/login_banner_two.png';
        Storage::disk('public')->put($first, base64_decode(substr(self::ONE_PIXEL_PNG_BASE64, strpos(self::ONE_PIXEL_PNG_BASE64, ',') + 1)));
        Storage::disk('public')->put($second, base64_decode(substr(self::ONE_PIXEL_PNG_BASE64, strpos(self::ONE_PIXEL_PNG_BASE64, ',') + 1)));

        Setting::updateOrCreate(
            ['key' => 'login_banners'],
            ['value' => json_encode([$first, $second])]
        );
        Setting::updateOrCreate(['key' => 'login_slider_interval'], ['value' => '7']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('/storage/pwa/login_banner_one.png', false)
            ->assertSee('/storage/pwa/login_banner_two.png', false)
            ->assertSee('login-ken-burns-0', false)
            ->assertSee('login-ken-burns-1', false)
            ->assertSee('intervalMs: 7000', false)
            ->assertSee('aria-label="Slide 1"', false)
            ->assertSee('aria-label="Slide 2"', false)
            ->assertDontSee('aria-label="Slide 3"', false);
    }

    public function test_super_admin_can_add_reorder_remove_and_clear_login_banners(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        $admin->assignRole('Super Admin');
        $this->actingAs($admin);

        Livewire::withoutLazyLoading();
        $component = Volt::test('settings.pwa')
            ->set('new_login_banner', self::ONE_PIXEL_PNG_BASE64)
            ->set('new_login_banner', self::ONE_PIXEL_PNG_BASE64);

        $banners = $component->get('login_banners');
        $this->assertCount(2, $banners);
        Storage::disk('public')->assertExists($banners[0]);
        Storage::disk('public')->assertExists($banners[1]);

        // Reorder second banner up
        $component->call('moveLoginBanner', 1, 'up');
        $reordered = $component->get('login_banners');
        $this->assertSame($banners[1], $reordered[0]);
        $this->assertSame($banners[0], $reordered[1]);

        // Remove first banner
        $removedPath = $reordered[0];
        $component->call('removeLoginBanner', 0);
        $afterRemove = $component->get('login_banners');
        $this->assertCount(1, $afterRemove);
        Storage::disk('public')->assertMissing($removedPath);
        Storage::disk('public')->assertExists($afterRemove[0]);

        // Clear all banners
        $lastPath = $afterRemove[0];
        $component->call('clearLoginBanners');
        $this->assertCount(0, $component->get('login_banners'));
        Storage::disk('public')->assertMissing($lastPath);
        $this->assertNull(Setting::where('key', 'login_banners')->first());
    }
}
