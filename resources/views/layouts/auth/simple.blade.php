<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    @php
        $appName = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_name', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return config('app.name', 'Workspace App');
            return \App\Models\Setting::where('key', 'pwa_name')->value('value') ?? config('app.name', 'Workspace App');
        });
        $pwaIcon = \Illuminate\Support\Facades\Cache::rememberForever('setting_pwa_icon', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
            return \App\Models\Setting::where('key', 'pwa_icon')->value('value');
        });
        $rawBanners = \Illuminate\Support\Facades\Cache::rememberForever('setting_login_banners', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return [];
            $json = \App\Models\Setting::where('key', 'login_banners')->value('value');
            $decoded = is_string($json) ? json_decode($json, true) : null;
            return is_array($decoded) ? $decoded : [];
        });
        $legacyBanner = \Illuminate\Support\Facades\Cache::rememberForever('setting_login_banner', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return null;
            return \App\Models\Setting::where('key', 'login_banner')->value('value');
        });
        $candidateBanners = !empty($rawBanners)
            ? $rawBanners
            : ($legacyBanner ? [$legacyBanner] : []);
        $bannerUrls = [];
        foreach ($candidateBanners as $bannerPath) {
            if (is_string($bannerPath) && $bannerPath !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($bannerPath)) {
                $bannerUrls[] = '/storage/' . ltrim($bannerPath, '/');
            }
        }
        $hasCustomBanners = count($bannerUrls) > 0;
        $slideCount = $hasCustomBanners ? count($bannerUrls) : 3;
        $sliderInterval = (int) \Illuminate\Support\Facades\Cache::rememberForever('setting_login_slider_interval', function () {
            if (!\Illuminate\Support\Facades\Schema::hasTable('settings')) return 5;
            return (int) (\App\Models\Setting::where('key', 'login_slider_interval')->value('value') ?? 5);
        });
        $sliderInterval = max(3, min(15, $sliderInterval));
        $initialCompact = ! request()->routeIs('login') || $errors->any() || filled(old('email')) || session()->has('status');
    @endphp
    <body class="min-h-[100dvh] bg-white dark:bg-zinc-950 text-zinc-900 dark:text-zinc-100 antialiased selection:bg-[var(--login-accent)]/25">
        <div
            class="min-h-[100dvh] w-full flex flex-col sm:items-center sm:justify-center sm:px-6 sm:py-8 sm:bg-zinc-100 sm:dark:bg-zinc-950 overflow-x-hidden"
            x-data="{
                heroCompact: @js($initialCompact),
                activeSlide: 0,
                slideCount: {{ $slideCount }},
                intervalMs: {{ $sliderInterval * 1000 }},
                paused: false,
                timer: null,
                init() {
                    this.startSlider();
                },
                destroy() {
                    this.stopSlider();
                },
                startSlider() {
                    this.stopSlider();
                    if (this.slideCount <= 1) return;
                    this.timer = setInterval(() => {
                        if (!this.paused && !document.hidden) {
                            this.activeSlide = (this.activeSlide + 1) % this.slideCount;
                        }
                    }, this.intervalMs);
                },
                stopSlider() {
                    if (this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                },
                goToSlide(idx) {
                    this.activeSlide = idx;
                    this.startSlider();
                }
            }"
            x-on:login-hero-mode.window="heroCompact = Boolean($event.detail?.compact)"
        >
            {{-- Container: full-screen edge-to-edge on mobile, sleek phone-proportioned card on sm+ --}}
            <div class="w-full sm:max-w-[420px] flex-1 sm:flex-initial flex flex-col bg-white dark:bg-zinc-950 sm:dark:bg-zinc-900 sm:rounded-3xl sm:overflow-hidden sm:shadow-2xl sm:shadow-zinc-900/10 sm:dark:shadow-black/50 sm:border sm:border-zinc-200/80 sm:dark:border-zinc-800">

                {{-- Top Hero Area: fills ~71dvh on Passkey screen so image sits right above Passkey CTA, glides to ~26dvh when form opens --}}
                <div
                    @mouseenter="paused = true"
                    @mouseleave="paused = false"
                    class="relative w-full shrink-0 overflow-hidden bg-[var(--login-accent)] transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                    :class="heroCompact
                        ? 'h-[26dvh] min-h-[165px] max-h-[210px] sm:h-44'
                        : 'h-[71dvh] min-h-[410px] sm:h-[450px]'"
                >
                    @if($hasCustomBanners)
                        @foreach($bannerUrls as $idx => $bannerUrl)
                            <div
                                class="absolute inset-0 transition-opacity duration-1000 ease-in-out"
                                :class="activeSlide === {{ $idx }} ? 'opacity-100 z-[1]' : 'opacity-0 z-0 pointer-events-none'"
                                aria-hidden="true"
                            >
                                <img
                                    src="{{ $bannerUrl }}"
                                    alt="{{ $appName }} - Slide {{ $idx + 1 }}"
                                    class="w-full h-full object-cover object-center login-ken-burns-{{ $idx % 3 }}"
                                />
                            </div>
                        @endforeach
                        <div class="absolute inset-0 z-[2] bg-gradient-to-b from-black/35 via-black/5 to-black/25 pointer-events-none"></div>
                    @else
                        {{-- Built-in Slide 1: Animated Topographic Contours --}}
                        <div
                            class="absolute inset-0 transition-opacity duration-1000 ease-in-out"
                            :class="activeSlide === 0 ? 'opacity-100 z-[1]' : 'opacity-0 z-0 pointer-events-none'"
                            aria-hidden="true"
                        >
                            <div class="absolute inset-0 bg-gradient-to-br from-white/10 via-transparent to-black/20"></div>
                            <svg class="absolute inset-0 w-full h-full pointer-events-none select-none login-ken-burns-0" viewBox="0 0 420 420" preserveAspectRatio="xMidYMid slice" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <g stroke="white" stroke-opacity="0.24" stroke-width="1.35">
                                    <path d="M-30,45 C40,10 110,85 170,40 C230,-5 290,70 370,25 C410,2 440,35 460,55" />
                                    <path d="M-25,105 C55,50 120,140 190,90 C255,45 315,125 395,75 C430,52 450,80 465,105" />
                                    <path d="M-20,175 C60,115 140,205 215,150 C285,100 340,185 425,135 C450,120 465,140 475,165" />
                                    <path d="M-15,245 C75,185 155,265 235,210 C310,158 360,240 445,195" />
                                    <path d="M-15,315 C85,255 165,335 245,280 C320,228 370,310 455,265" />
                                    <path d="M35,18 C75,-10 125,20 118,62 C111,105 55,112 30,78 C8,48 6,38 35,18 Z" />
                                    <path d="M52,35 C76,18 102,36 98,60 C94,84 62,88 47,68 C34,51 35,47 52,35 Z" />
                                    <path d="M230,95 C270,62 338,82 332,135 C326,188 258,202 222,164 C192,132 198,121 230,95 Z" />
                                    <path d="M250,115 C275,94 316,106 312,138 C308,170 267,178 245,155 C227,136 230,131 250,115 Z" />
                                    <path d="M270,132 C284,120 302,127 299,143 C296,159 276,163 266,151 C258,142 260,140 270,132 Z" />
                                    <path d="M72,215 C115,185 178,215 168,265 C158,312 95,320 62,284 C35,255 40,238 72,215 Z" />
                                    <path d="M92,235 C118,216 155,234 149,264 C143,293 105,298 85,276 C69,258 72,249 92,235 Z" />
                                    <path d="M340,240 C375,218 420,242 412,286 C404,328 352,332 326,300 C305,274 313,257 340,240 Z" />
                                </g>
                            </svg>
                        </div>

                        {{-- Built-in Slide 2: Floating Kanban & Workflow Cards --}}
                        <div
                            class="absolute inset-0 transition-opacity duration-1000 ease-in-out"
                            :class="activeSlide === 1 ? 'opacity-100 z-[1]' : 'opacity-0 z-0 pointer-events-none'"
                            aria-hidden="true"
                        >
                            <div class="absolute inset-0 bg-gradient-to-tr from-black/25 via-transparent to-white/15"></div>
                            <svg class="absolute inset-0 w-full h-full pointer-events-none select-none login-ken-burns-1" viewBox="0 0 420 420" preserveAspectRatio="xMidYMid slice" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <defs>
                                    <pattern id="login-grid-1" width="32" height="32" patternUnits="userSpaceOnUse">
                                        <circle cx="2" cy="2" r="1" fill="white" fill-opacity="0.18" />
                                    </pattern>
                                </defs>
                                <rect width="420" height="420" fill="url(#login-grid-1)" />
                                <g class="login-float-slow">
                                    <rect x="44" y="102" width="104" height="156" rx="14" fill="white" fill-opacity="0.12" stroke="white" stroke-opacity="0.26" />
                                    <rect x="56" y="118" width="52" height="8" rx="4" fill="white" fill-opacity="0.45" />
                                    <rect x="56" y="138" width="80" height="34" rx="8" fill="white" fill-opacity="0.20" />
                                    <rect x="56" y="180" width="80" height="34" rx="8" fill="white" fill-opacity="0.16" />
                                    <rect x="56" y="222" width="58" height="22" rx="6" fill="white" fill-opacity="0.14" />
                                </g>
                                <g class="login-float-drift">
                                    <rect x="162" y="82" width="108" height="180" rx="14" fill="white" fill-opacity="0.16" stroke="white" stroke-opacity="0.32" />
                                    <rect x="174" y="98" width="60" height="8" rx="4" fill="white" fill-opacity="0.55" />
                                    <rect x="174" y="118" width="84" height="40" rx="8" fill="white" fill-opacity="0.24" />
                                    <rect x="174" y="166" width="84" height="34" rx="8" fill="white" fill-opacity="0.18" />
                                    <rect x="174" y="208" width="84" height="38" rx="8" fill="white" fill-opacity="0.14" />
                                </g>
                                <g class="login-float-slow">
                                    <rect x="284" y="116" width="100" height="148" rx="14" fill="white" fill-opacity="0.12" stroke="white" stroke-opacity="0.25" />
                                    <rect x="296" y="132" width="48" height="8" rx="4" fill="white" fill-opacity="0.45" />
                                    <rect x="296" y="152" width="76" height="34" rx="8" fill="white" fill-opacity="0.20" />
                                    <rect x="296" y="194" width="76" height="30" rx="8" fill="white" fill-opacity="0.15" />
                                </g>
                                <path d="M136,155 C150,155 150,138 162,138" stroke="white" stroke-opacity="0.42" stroke-width="1.5" stroke-dasharray="4 4" />
                                <path d="M258,182 C272,182 272,168 284,168" stroke="white" stroke-opacity="0.42" stroke-width="1.5" stroke-dasharray="4 4" />
                            </svg>
                        </div>

                        {{-- Built-in Slide 3: OKR & Analytics Progress --}}
                        <div
                            class="absolute inset-0 transition-opacity duration-1000 ease-in-out"
                            :class="activeSlide === 2 ? 'opacity-100 z-[1]' : 'opacity-0 z-0 pointer-events-none'"
                            aria-hidden="true"
                        >
                            <div class="absolute inset-0 bg-gradient-to-bl from-white/15 via-transparent to-black/25"></div>
                            <svg class="absolute inset-0 w-full h-full pointer-events-none select-none login-ken-burns-2" viewBox="0 0 420 420" preserveAspectRatio="xMidYMid slice" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <g stroke="white" stroke-opacity="0.15" stroke-width="1">
                                    <line x1="30" y1="110" x2="390" y2="110" />
                                    <line x1="30" y1="165" x2="390" y2="165" />
                                    <line x1="30" y1="220" x2="390" y2="220" />
                                    <line x1="30" y1="275" x2="390" y2="275" />
                                </g>
                                <g class="login-float-drift">
                                    <rect x="64" y="218" width="32" height="68" rx="8" fill="white" fill-opacity="0.16" />
                                    <rect x="116" y="188" width="32" height="98" rx="8" fill="white" fill-opacity="0.20" />
                                    <rect x="168" y="160" width="32" height="126" rx="8" fill="white" fill-opacity="0.24" />
                                    <rect x="220" y="132" width="32" height="154" rx="8" fill="white" fill-opacity="0.28" />
                                    <rect x="272" y="108" width="32" height="178" rx="8" fill="white" fill-opacity="0.34" />
                                </g>
                                <path d="M72,210 C120,192 155,152 210,140 C262,128 300,98 348,82" stroke="white" stroke-opacity="0.55" stroke-width="2.5" stroke-linecap="round" />
                                <g class="login-float-slow">
                                    <circle cx="332" cy="148" r="42" stroke="white" stroke-opacity="0.25" stroke-width="1.5" />
                                    <circle cx="332" cy="148" r="28" stroke="white" stroke-opacity="0.4" stroke-width="2.5" stroke-dasharray="120 55" />
                                    <circle cx="332" cy="148" r="10" fill="white" fill-opacity="0.45" />
                                </g>
                            </svg>
                        </div>
                    @endif

                    {{-- Top Bar: Subtle Brand Pill & Slide Indicator --}}
                    <div class="relative z-10 flex items-center justify-between gap-3 px-6 pt-[max(1.25rem,env(safe-area-inset-top))] sm:pt-5">
                        <div class="flex items-center gap-2.5 min-w-0">
                            @if($pwaIcon)
                                <div class="h-9 w-9 rounded-xl bg-white/95 dark:bg-zinc-900/95 p-0.5 shadow-sm overflow-hidden shrink-0">
                                    <img src="/storage/{{ ltrim($pwaIcon, '/') }}" alt="{{ $appName }}" class="w-full h-full object-cover rounded-[10px]">
                                </div>
                            @endif
                            <span class="text-xs font-semibold tracking-wide text-white/95 drop-shadow-sm truncate">
                                {{ $appName }}
                            </span>
                        </div>

                        @if($slideCount > 1)
                            <div class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-full bg-black/20 backdrop-blur-xs shrink-0" role="tablist" aria-label="Slide gambar login">
                                @for($i = 0; $i < $slideCount; $i++)
                                    <button
                                        type="button"
                                        @click="goToSlide({{ $i }})"
                                        aria-label="Slide {{ $i + 1 }}"
                                        :aria-selected="activeSlide === {{ $i }}"
                                        class="h-1.5 rounded-full transition-all duration-300 cursor-pointer"
                                        :class="activeSlide === {{ $i }} ? 'w-5 bg-white' : 'w-1.5 bg-white/45 hover:bg-white/75'"
                                    ></button>
                                @endfor
                            </div>
                        @endif
                    </div>

                    {{-- Organic S-Wave Cutout --}}
                    <svg class="absolute z-[3] bottom-0 left-0 w-full h-24 sm:h-20 pointer-events-none select-none block" viewBox="0 0 1440 240" preserveAspectRatio="none" xmlns="http://www.w3.org/2000/svg">
                        <path
                            d="M0,75 C260,-20 530,5 810,125 C1060,230 1285,230 1440,165 L1440,245 L0,245 Z"
                            class="fill-white dark:fill-zinc-950 sm:dark:fill-zinc-900"
                        />
                    </svg>
                </div>

                {{-- Lower Form Content Area (-mt-1 eliminates any 1px sub-pixel hairline seam) --}}
                <div class="relative z-10 -mt-1 flex-1 flex flex-col justify-between px-6 sm:px-8 pt-0 pb-[max(1rem,env(safe-area-inset-bottom))] sm:pb-6 bg-white dark:bg-zinc-950 sm:dark:bg-zinc-900">
                    <div class="flex-1 flex flex-col">
                        {{ $slot }}
                    </div>

                    <p class="text-center text-[11px] text-zinc-400 dark:text-zinc-500 pt-3 shrink-0">
                        &copy; {{ date('Y') }} {{ $appName }}
                    </p>
                </div>
            </div>
        </div>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
