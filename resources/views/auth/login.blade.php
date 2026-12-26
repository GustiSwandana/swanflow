<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full bg-slate-100 dark:bg-[#090A0F]">
<head>
    <meta charset="utf-8">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, interactive-widget=resizes-content">
    <meta name="theme-color" content="#090A0F">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="SwanFlow">
    <meta name="color-scheme" content="light dark">
    <meta name="description" content="Masuk ke SwanFlow: Personal Financial Tracker Gusti Swandana">
    <meta name="author" content="Gusti Swandana">

    <!-- Instant Dark Mode Script & Android Engine Detection -->
    <script>
        (function() {
            try {
                if (window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true || document.referrer.includes('android-app://')) {
                    document.documentElement.classList.add('is-standalone-pwa');
                }
                if (/Android/i.test(navigator.userAgent)) {
                    document.documentElement.classList.add('is-android');
                }
                const savedTheme = localStorage.getItem('swanflow_theme');
                const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
                if (savedTheme === 'dark' || (!savedTheme && prefersDark)) {
                    document.documentElement.classList.add('dark');
                    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', '#090A0F');
                } else {
                    document.documentElement.classList.remove('dark');
                    document.querySelector('meta[name="theme-color"]')?.setAttribute('content', '#f8fafc');
                }
            } catch (e) {}
        })();
    </script>

    <!-- PWA Icons & Apple Splash Screens -->
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/svg+xml" href="/icons/icon.svg">
    <link rel="alternate icon" type="image/png" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png">

    <link rel="apple-touch-startup-image" media="screen and (device-width: 430px) and (device-height: 932px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="/icons/splash/splash-1290x2796.png">
    <link rel="apple-touch-startup-image" media="screen and (device-width: 393px) and (device-height: 852px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="/icons/splash/splash-1179x2556.png">
    <link rel="apple-touch-startup-image" media="screen and (device-width: 428px) and (device-height: 926px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="/icons/splash/splash-1284x2778.png">
    <link rel="apple-touch-startup-image" media="screen and (device-width: 390px) and (device-height: 844px) and (-webkit-device-pixel-ratio: 3) and (orientation: portrait)" href="/icons/splash/splash-1170x2532.png">
    <link rel="apple-touch-startup-image" media="screen and (device-width: 375px) and (device-height: 667px) and (-webkit-device-pixel-ratio: 2) and (orientation: portrait)" href="/icons/splash/splash-750x1334.png">

    <title>Masuk - SwanFlow Tracker</title>

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --sat: env(safe-area-inset-top, 0px);
            --sab: env(safe-area-inset-bottom, 0px);
        }
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Plus Jakarta Sans', system-ui, sans-serif;
            min-height: 100dvh;
        }
        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            20%, 60% { transform: translateX(-8px); }
            40%, 80% { transform: translateX(8px); }
        }
        .animate-shake {
            animation: shake 0.4s ease-in-out;
        }
        @media (prefers-reduced-motion: reduce) {
            .animate-shake {
                animation: none;
            }
        }
    </style>
</head>
<body class="min-h-full bg-slate-100 dark:bg-[#090A0F] flex justify-center text-slate-800 dark:text-zinc-100 antialiased selection:bg-emerald-500 selection:text-white">
    <!-- Frame Container -->
    <main class="w-full max-w-md min-h-full min-h-[100dvh] bg-slate-50 dark:bg-[#090A0F] text-slate-800 dark:text-zinc-100 relative flex flex-col justify-between p-6 shadow-2xl border-x border-slate-200/80 dark:border-white/[0.08] transition-colors duration-200" style="padding-top: max(1.5rem, calc(var(--sat) + 1rem)); padding-bottom: max(1.5rem, calc(var(--sab) + 1rem));">

        <!-- Top Header & Theme Switcher -->
        <header class="flex items-center justify-between mb-6">
            <div class="flex items-center gap-2.5">
                <x-app-logo class="w-9 h-9" variant="badge" />
                <span class="text-base font-extrabold tracking-tight text-slate-900 dark:text-white">SwanFlow</span>
            </div>

            <button type="button"
                    onclick="toggleSwanFlowTheme()"
                    aria-label="Toggle Mode Gelap atau Terang"
                    class="min-w-[44px] min-h-[44px] w-11 h-11 flex items-center justify-center rounded-full text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-amber-400 hover:bg-slate-200/60 dark:hover:bg-slate-800/80 active:scale-95 transition-all cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                <svg aria-hidden="true" class="w-5 h-5 hidden dark:block text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386l-1.591 1.591M21 12h-2.25m-.386 6.364l-1.591-1.591M12 18.75V21m-4.773-4.227l-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0z" />
                </svg>
                <svg aria-hidden="true" class="w-5 h-5 block dark:hidden text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0118 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 003 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 009.002-5.998z" />
                </svg>
            </button>
        </header>

        <!-- Flash Message -->
        @if(session('success'))
            <div class="mb-4 bg-emerald-500/15 border border-emerald-500/30 text-emerald-700 dark:text-emerald-300 px-4 py-3 rounded-2xl text-xs font-semibold flex items-center gap-2">
                <svg aria-hidden="true" class="w-4 h-4 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                </svg>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        @if(session('warning') || request('expired'))
            <div class="mb-4 bg-amber-500/15 border border-amber-500/30 text-amber-700 dark:text-amber-300 px-4 py-3 rounded-2xl text-xs font-semibold flex items-center gap-2.5 shadow-xs">
                <svg aria-hidden="true" class="w-4 h-4 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z" />
                </svg>
                <span>{{ session('warning') ?? 'Sesi Anda telah berakhir karena tidak ada aktivitas demi keamanan akun keuangan Anda. Silakan masukkan PIN atau gunakan Face ID.' }}</span>
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 bg-rose-500/15 border border-rose-500/30 text-rose-700 dark:text-rose-300 px-4 py-3 rounded-2xl text-xs font-semibold">
                <ul class="list-disc list-inside space-y-1">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- 1. BANKING LOCK SCREEN (Default view for enrolled user, hidden if email login has errors) -->
        <section id="banking-lock-screen" class="{{ $errors->any() ? 'hidden ' : '' }}flex-1 flex flex-col justify-between my-auto">
            <!-- User Profile Avatar & Greeting -->
            <div class="text-center pt-2">
                <div class="relative inline-block mx-auto mb-3">
                    <div class="w-16 h-16 rounded-2xl bg-gradient-to-tr from-[#090A0F] to-[#181B26] text-emerald-400 font-extrabold text-xl flex items-center justify-center shadow-lg ring-4 ring-emerald-500/25 border border-white/[0.08]">
                        {{ strtoupper(collect(explode(' ', trim($enrolledUser->name ?? 'GS')))->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->implode('')) }}
                    </div>
                    <span class="absolute -bottom-1 -right-1 w-4 h-4 bg-emerald-500 rounded-full ring-2 ring-white dark:ring-[#090A0F]"></span>
                </div>
                <span class="label-micro text-slate-400 dark:text-zinc-400 block">Selamat Datang</span>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white mt-0.5 tracking-tight">
                    {{ $enrolledUser->name ?? 'Gusti Swandana' }}
                </h1>
                <p id="lock-screen-subtitle" class="text-xs text-slate-500 dark:text-zinc-400 mt-1">
                    Masukkan 6-digit PIN atau pindai Face ID untuk membuka
                </p>

                <!-- Quick 1-Tap M-Banking Biometric Pill (Shown when this device is bound) -->
                <div id="quick-biometric-bar" class="{{ ($isDeviceBiometricBound ?? false) ? '' : 'hidden ' }}mt-3.5 flex justify-center">
                    <button type="button"
                            id="face-id-quick-btn"
                            onclick="authenticateWithFaceId()"
                            class="min-h-[44px] px-4 py-2 rounded-2xl bg-emerald-500/15 hover:bg-emerald-500/25 active:scale-95 border border-emerald-500/35 text-emerald-700 dark:text-emerald-300 text-xs font-bold inline-flex items-center gap-2 transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                        <span id="face-id-quick-icon" class="flex items-center" aria-hidden="true">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M4 8V6a2 2 0 0 1 2-2h2" />
                                <path d="M4 16v2a2 2 0 0 0 2 2h2" />
                                <path d="M16 4h2a2 2 0 0 1 2 2v2" />
                                <path d="M16 20h2a2 2 0 0 0 2-2v-2" />
                                <path d="M9 10h.01" />
                                <path d="M15 10h.01" />
                                <path d="M9.5 15a3.5 3.5 0 0 0 5 0" />
                                <path d="M12 11v2" />
                            </svg>
                        </span>
                        <span id="face-id-quick-label">Login dengan Face ID</span>
                    </button>
                </div>
            </div>

            <!-- PIN Indicator Dots & Inline Biometric Status -->
            <div class="py-2">
                <div id="pin-dots-container" class="flex items-center justify-center gap-3.5 my-2 transition-transform">
                    <div id="pin-dot-0" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                    <div id="pin-dot-1" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                    <div id="pin-dot-2" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                    <div id="pin-dot-3" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                    <div id="pin-dot-4" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                    <div id="pin-dot-5" class="w-3.5 h-3.5 rounded-full border-2 border-slate-300 dark:border-white/20 bg-transparent transition-all duration-150"></div>
                </div>
                <div id="pin-error-message" role="status" aria-live="polite" class="text-xs font-semibold text-rose-500 text-center min-h-[20px] px-2"></div>
            </div>

            <!-- Mobile Banking Numeric Keypad -->
            <div class="grid grid-cols-3 gap-2.5 max-w-[290px] mx-auto w-full select-none">
                <button type="button" onclick="appendPinDigit('1')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">1</button>
                <button type="button" onclick="appendPinDigit('2')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">2</button>
                <button type="button" onclick="appendPinDigit('3')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">3</button>

                <button type="button" onclick="appendPinDigit('4')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">4</button>
                <button type="button" onclick="appendPinDigit('5')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">5</button>
                <button type="button" onclick="appendPinDigit('6')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">6</button>

                <button type="button" onclick="appendPinDigit('7')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">7</button>
                <button type="button" onclick="appendPinDigit('8')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">8</button>
                <button type="button" onclick="appendPinDigit('9')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">9</button>

                <!-- Face ID / Biometric Quick Trigger Button -->
                <button type="button"
                        id="face-id-keypad-btn"
                        onclick="authenticateWithFaceId()"
                        aria-label="Login dengan Face ID"
                        class="min-h-[58px] rounded-2xl liquid-card bg-emerald-500/10 hover:bg-emerald-500/20 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 border border-emerald-500/30 dark:border-emerald-400/30 text-emerald-600 dark:text-emerald-400 shadow-xs active:scale-90 transition-all flex flex-col items-center justify-center gap-0.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <div id="face-id-keypad-icon" class="flex items-center justify-center" aria-hidden="true">
                        <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 8V6a2 2 0 0 1 2-2h2" />
                            <path d="M4 16v2a2 2 0 0 0 2 2h2" />
                            <path d="M16 4h2a2 2 0 0 1 2 2v2" />
                            <path d="M16 20h2a2 2 0 0 0 2-2v-2" />
                            <path d="M9 10h.01" />
                            <path d="M15 10h.01" />
                            <path d="M9.5 15a3.5 3.5 0 0 0 5 0" />
                            <path d="M12 11v2" />
                        </svg>
                    </div>
                    <span id="face-id-keypad-label" class="text-[10px] font-bold">Face ID</span>
                </button>

                <button type="button" onclick="appendPinDigit('0')" class="min-h-[58px] rounded-2xl liquid-card bg-white dark:bg-[#12141D]/90 hover:dark:bg-[#181B26] border border-slate-200/80 dark:border-white/[0.08] dark:border-t-white/[0.14] text-xl font-bold text-slate-800 dark:text-zinc-100 shadow-xs active:scale-90 active:bg-slate-100 dark:active:bg-[#181B26] transition-all cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">0</button>

                <!-- Backspace Key -->
                <button type="button"
                        onclick="removePinDigit()"
                        aria-label="Hapus angka"
                        class="min-h-[58px] rounded-2xl bg-transparent border border-transparent text-slate-400 hover:text-slate-600 dark:hover:text-zinc-200 shadow-none active:scale-90 transition-all flex items-center justify-center cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <svg aria-hidden="true" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9.75L14.25 12m0 0l2.25 2.25M14.25 12l2.25-2.25M14.25 12L12 14.25m-2.58 4.92l-6.375-6.375a1.125 1.125 0 010-1.59L9.42 4.83c.21-.211.497-.33.795-.33H19.5a2.25 2.25 0 012.25 2.25v10.5a2.25 2.25 0 01-2.25 2.25h-9.284c-.298 0-.585-.119-.795-.33z" />
                    </svg>
                </button>
            </div>

            <!-- Switch to Password Login & Forgot PIN -->
            <div class="pt-3 text-center flex flex-col items-center gap-1.5">
                <button type="button" onclick="toggleLoginView('password')" class="min-h-[44px] px-3 text-xs font-semibold text-emerald-600 dark:text-emerald-400 hover:underline transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-xl">
                    Masuk dengan Email & Password
                </button>
                <button type="button" onclick="toggleLoginView('password')" class="text-[11px] text-slate-400 hover:text-slate-600 dark:hover:text-zinc-300 transition-colors cursor-pointer">
                    Lupa PIN 6-Digit? Masuk dengan Akun
                </button>
            </div>
        </section>

        <!-- 2. EMAIL & PASSWORD SCREEN (Alternative view, visible by default if email login had errors) -->
        <section id="email-password-screen" class="{{ $errors->any() ? '' : 'hidden ' }}flex-1 flex flex-col justify-center my-auto">
            <div class="mb-4">
                <button type="button" id="back-to-pin-btn" onclick="toggleLoginView('pin')" class="inline-flex items-center gap-1.5 min-h-[44px] text-xs font-bold text-emerald-600 dark:text-emerald-400 hover:underline mb-2 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500 rounded-lg">
                    ← Kembali ke PIN & Face ID
                </button>
                <h2 class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight mt-1">Masuk Akun</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Masukkan kredensial akun Anda.</p>
            </div>

            <!-- Login Form (Intentionally uses standard email autocomplete without passkey autofill) -->
            <form id="email-password-form" method="POST" action="{{ route('login') }}" class="space-y-4" onsubmit="handleFormSubmit(event)">
                @csrf

                <!-- Email -->
                <div>
                    <label for="email" class="block text-xs font-semibold text-slate-600 dark:text-slate-300 mb-1.5">Email</label>
                    <div class="relative">
                        <input id="email"
                               type="email"
                               name="email"
                               value="{{ old('email', 'gustiswandana@swanflow.com') }}"
                               required
                               autocomplete="email"
                               placeholder="nama@swanflow.com"
                               class="w-full min-h-[48px] px-3.5 py-2.5 bg-white dark:bg-[#12141D]/90 border border-slate-200 dark:border-white/[0.08] rounded-2xl text-base sm:text-sm font-medium text-slate-800 dark:text-zinc-100 placeholder-slate-400 dark:placeholder-zinc-500 focus:outline-none focus:border-emerald-500 dark:focus:border-emerald-400 focus:ring-2 focus:ring-emerald-500/20 transition-all">
                    </div>
                </div>

                <!-- Password -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="password" class="block text-xs font-semibold text-slate-600 dark:text-slate-300">Password</label>
                    </div>
                    <div class="relative">
                        <input id="password"
                               type="password"
                               name="password"
                               required
                               autocomplete="current-password"
                               placeholder="••••••••"
                               class="w-full min-h-[48px] px-3.5 py-2.5 pr-12 bg-white dark:bg-[#12141D]/90 border border-slate-200 dark:border-white/[0.08] rounded-2xl text-base sm:text-sm font-medium text-slate-800 dark:text-zinc-100 placeholder-slate-400 dark:placeholder-zinc-500 focus:outline-none focus:border-emerald-500 dark:focus:border-emerald-400 focus:ring-2 focus:ring-emerald-500/20 transition-all">
                        <button type="button"
                                onclick="togglePasswordVisibility()"
                                aria-label="Lihat Password"
                                class="absolute right-2 top-1/2 -translate-y-1/2 min-w-[44px] min-h-[44px] flex items-center justify-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer">
                            <svg id="eye-icon" aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Remember Me -->
                <div class="flex items-center justify-between pt-1">
                    <label for="remember" class="flex items-center gap-2 cursor-pointer min-h-[44px]">
                        <input id="remember" type="checkbox" name="remember" value="1" checked class="w-4 h-4 rounded-md border-slate-300 dark:border-slate-700 text-emerald-600 focus:ring-emerald-500/30 cursor-pointer">
                        <span class="text-xs font-medium text-slate-600 dark:text-slate-400">Ingat Saya di Perangkat Ini</span>
                    </label>
                </div>

                <!-- Submit Button -->
                <div class="pt-2">
                    <button type="submit" class="w-full min-h-[48px] py-3 px-4 rounded-2xl bg-gradient-to-r from-emerald-500 via-teal-500 to-emerald-600 hover:from-emerald-400 hover:to-teal-400 text-white font-bold text-sm shadow-lg shadow-emerald-500/25 active:scale-[0.98] transition-all flex items-center justify-center gap-2 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-400">
                        <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                        </svg>
                        Masuk dengan Akun
                    </button>
                </div>
            </form>

            <!-- Face ID / Biometric Alternate Button -->
            <div class="mt-4 pt-3 border-t border-slate-200/80 dark:border-slate-800">
                <button type="button" id="face-id-alt-btn" onclick="authenticateWithFaceId()" class="w-full min-h-[44px] py-2.5 px-3 rounded-2xl bg-slate-100 hover:bg-slate-200 dark:bg-[#181B26] dark:hover:bg-[#1E2333] border border-slate-200/80 dark:border-white/[0.08] text-slate-700 dark:text-zinc-200 font-bold text-xs flex items-center justify-center gap-2 transition-all cursor-pointer disabled:opacity-60 disabled:cursor-not-allowed focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500">
                    <span id="face-id-alt-icon" class="flex items-center" aria-hidden="true">
                        <svg class="w-4 h-4 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 8V6a2 2 0 0 1 2-2h2" />
                            <path d="M4 16v2a2 2 0 0 0 2 2h2" />
                            <path d="M16 4h2a2 2 0 0 1 2 2v2" />
                            <path d="M16 20h2a2 2 0 0 0 2-2v-2" />
                            <path d="M9 10h.01" />
                            <path d="M15 10h.01" />
                            <path d="M9.5 15a3.5 3.5 0 0 0 5 0" />
                            <path d="M12 11v2" />
                        </svg>
                    </span>
                    <span id="face-id-alt-label">Login dengan Face ID</span>
                </button>
                <p id="face-id-alt-status" role="status" aria-live="polite" class="text-[11px] font-semibold text-center text-rose-500 mt-2 min-h-[16px]"></p>
            </div>
        </section>

        <!-- Footer -->
        <footer class="text-center pt-6 text-[11px] text-slate-400 space-y-1">
            <div>SwanFlow Personal Finance &bull; Versi 1.3.0 PWA</div>
            <div class="text-[10px] text-slate-400/80">Dibuat oleh <strong class="font-bold text-slate-600 dark:text-slate-300">Gusti Swandana</strong></div>
        </footer>

    </main>

    <script>
        const DEVICE_BIO_STORAGE_KEY = 'swanflow_device_bio_id';
        const SERVER_DEVICE_BOUND = {{ ($isDeviceBiometricBound ?? false) ? 'true' : 'false' }};
        const CHALLENGE_TTL_MS = 90000;

        let currentPin = '';
        const maxPinLength = 6;
        let isBiometricBusy = false;
        let cachedChallenge = null;
        let cachedChallengeAt = 0;

        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        const isAndroid = /Android/.test(navigator.userAgent);

        const fingerprintSvg = `<svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 10a2 2 0 0 0-2 2c0 1.02-.1 2.51-.26 4" />
            <path d="M14 13.12c0 2.38 0 6.38-1 8.88" />
            <path d="M2 12h1" />
            <path d="M21 12h1" />
            <path d="M5 19.5C5.5 18 6 15 6 12a6 6 0 0 1 .34-2" />
            <path d="M8.65 22c.21-.66.45-1.32.57-2" />
            <path d="M9 6.8a6 6 0 0 1 9 5.2v2" />
            <path d="M15 16.5c-.32 1.34-.84 2.87-1.5 4.5" />
            <path d="M18 19c.42-1 .73-2.18.9-3.5" />
            <path d="M7 10.5a8 8 0 0 1 12.5-3" />
        </svg>`;

        function getBiometricLabel() {
            if (isIOS) return 'Face ID';
            if (isAndroid) return 'Sidik Jari';
            return 'Biometrik';
        }

        function setInlineFeedback(message, tone = 'error') {
            const pinError = document.getElementById('pin-error-message');
            const altStatus = document.getElementById('face-id-alt-status');
            const colorClass = tone === 'success'
                ? 'text-emerald-600 dark:text-emerald-400'
                : (tone === 'info' ? 'text-slate-500 dark:text-zinc-400' : 'text-rose-500');

            [pinError, altStatus].forEach((el) => {
                if (!el) return;
                el.classList.remove('text-rose-500', 'text-emerald-600', 'dark:text-emerald-400', 'text-slate-500', 'dark:text-zinc-400');
                colorClass.split(' ').forEach((cls) => el.classList.add(cls));
                el.textContent = message;
            });
        }

        function clearPinError() {
            setInlineFeedback('', 'error');
        }

        function setBiometricButtonsBusy(busy) {
            isBiometricBusy = busy;
            ['face-id-keypad-btn', 'face-id-quick-btn', 'face-id-alt-btn'].forEach((id) => {
                const btn = document.getElementById(id);
                if (btn) btn.disabled = busy;
            });
        }

        function appendPinDigit(digit) {
            if (navigator.vibrate) {
                try { navigator.vibrate(10); } catch (e) {}
            }
            if (currentPin.length < maxPinLength) {
                currentPin += digit;
                updatePinDots();
                clearPinError();
                if (currentPin.length === maxPinLength) {
                    submitPin();
                }
            }
        }

        function removePinDigit() {
            if (navigator.vibrate) {
                try { navigator.vibrate(10); } catch (e) {}
            }
            if (currentPin.length > 0) {
                currentPin = currentPin.slice(0, -1);
                updatePinDots();
                clearPinError();
            }
        }

        function updatePinDots() {
            for (let i = 0; i < maxPinLength; i++) {
                const dot = document.getElementById('pin-dot-' + i);
                if (dot) {
                    if (i < currentPin.length) {
                        dot.classList.add('bg-emerald-500', 'border-emerald-500', 'scale-110');
                        dot.classList.remove('bg-transparent', 'border-slate-300', 'dark:border-white/20');
                    } else {
                        dot.classList.remove('bg-emerald-500', 'border-emerald-500', 'scale-110');
                        dot.classList.add('bg-transparent', 'border-slate-300', 'dark:border-white/20');
                    }
                }
            }
        }

        function getCurrentCsrfToken() {
            return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
        }

        async function getFreshCsrfToken() {
            try {
                const res = await fetch('{{ route("login") }}', {
                    headers: { 'Accept': 'text/html' },
                    cache: 'no-store'
                });
                const html = await res.text();
                const match = html.match(/meta name="csrf-token" content="([^"]+)"/)
                    || html.match(/name="_token" value="([^"]+)"/);
                if (match && match[1]) {
                    document.querySelectorAll('input[name="_token"]').forEach((input) => { input.value = match[1]; });
                    document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', match[1]);
                    return match[1];
                }
            } catch (e) {}
            return null;
        }

        async function postJsonWithCsrfRetry(url, payload) {
            let csrfToken = getCurrentCsrfToken();

            const execute = async (token) => fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token
                },
                body: JSON.stringify(payload)
            });

            let res = await execute(csrfToken);
            if (res.status === 419) {
                const fresh = await getFreshCsrfToken();
                if (fresh) {
                    res = await execute(fresh);
                }
            }
            return res;
        }

        async function handleFormSubmit(e) {
            const tokenInput = document.querySelector('input[name="_token"]');
            if (tokenInput && !tokenInput.value) {
                e.preventDefault();
                const fresh = await getFreshCsrfToken();
                if (fresh) tokenInput.value = fresh;
                e.target.submit();
            }
        }

        async function submitPin() {
            const dotsContainer = document.getElementById('pin-dots-container');

            try {
                const res = await postJsonWithCsrfRetry('{{ route("auth.pin.verify") }}', { pin: currentPin });
                const data = await res.json();

                if (res.ok && data.success) {
                    setInlineFeedback('PIN terverifikasi. Membuka SwanFlow...', 'success');
                    window.location.href = data.redirect || '/';
                } else {
                    if (dotsContainer) dotsContainer.classList.add('animate-shake');
                    setInlineFeedback(data.message || 'PIN yang Anda masukkan salah.', 'error');
                    setTimeout(() => {
                        if (dotsContainer) dotsContainer.classList.remove('animate-shake');
                        currentPin = '';
                        updatePinDots();
                    }, 500);
                }
            } catch (err) {
                setInlineFeedback('Gagal memverifikasi PIN. Silakan coba lagi.', 'error');
                currentPin = '';
                updatePinDots();
            }
        }

        function toggleLoginView(view) {
            const lockScreen = document.getElementById('banking-lock-screen');
            const passwordScreen = document.getElementById('email-password-screen');
            clearPinError();
            if (view === 'password') {
                lockScreen.classList.add('hidden');
                passwordScreen.classList.remove('hidden');
            } else {
                passwordScreen.classList.add('hidden');
                lockScreen.classList.remove('hidden');
            }
        }

        document.addEventListener('keydown', (e) => {
            const lockScreen = document.getElementById('banking-lock-screen');
            if (lockScreen && !lockScreen.classList.contains('hidden')) {
                if (e.key >= '0' && e.key <= '9') {
                    appendPinDigit(e.key);
                } else if (e.key === 'Backspace') {
                    removePinDigit();
                } else if (e.key === 'Escape') {
                    clearPinError();
                }
            }
        });

        function togglePasswordVisibility() {
            const input = document.getElementById('password');
            input.type = input.type === 'password' ? 'text' : 'password';
        }

        function toggleSwanFlowTheme() {
            const isDark = document.documentElement.classList.toggle('dark');
            const color = isDark ? '#090A0F' : '#f8fafc';
            localStorage.setItem('swanflow_theme', isDark ? 'dark' : 'light');
            document.querySelectorAll('meta[name="theme-color"]').forEach((m) => {
                m.removeAttribute('media');
                m.setAttribute('content', color);
            });
        }

        function base64UrlToUint8Array(base64Url) {
            if (!base64Url) return new Uint8Array(0);
            let base64 = base64Url.replace(/-/g, '+').replace(/_/g, '/');
            while (base64.length % 4 !== 0) {
                base64 += '=';
            }
            const binary = atob(base64);
            const bytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i++) {
                bytes[i] = binary.charCodeAt(i);
            }
            return bytes;
        }

        function bufferToBase64Url(buffer) {
            const bytes = new Uint8Array(buffer);
            let binary = '';
            for (let i = 0; i < bytes.byteLength; i++) {
                binary += String.fromCharCode(bytes[i]);
            }
            return btoa(binary).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
        }

        function getLocalDeviceCredentialId() {
            try {
                return localStorage.getItem(DEVICE_BIO_STORAGE_KEY) || null;
            } catch (e) {
                return null;
            }
        }

        function clearLocalDeviceCredentialId() {
            try {
                localStorage.removeItem(DEVICE_BIO_STORAGE_KEY);
            } catch (e) {}
            const quickBar = document.getElementById('quick-biometric-bar');
            if (quickBar) quickBar.classList.add('hidden');
        }

        function buildPublicKeyRequestOptions(data) {
            const allowCredentials = (data.allowCredentials || []).map((cred) => ({
                type: 'public-key',
                id: cred.id,
                transports: Array.isArray(cred.transports) && cred.transports.length > 0
                    ? cred.transports
                    : ['internal']
            }));

            const optionsJson = {
                challenge: data.challenge_b64url,
                rpId: data.rpId,
                allowCredentials: allowCredentials,
                userVerification: data.userVerification || 'required',
                timeout: data.timeout || 60000,
                hints: data.hints || ['client-device']
            };

            if (typeof PublicKeyCredential !== 'undefined' && typeof PublicKeyCredential.parseRequestOptionsFromJSON === 'function') {
                return PublicKeyCredential.parseRequestOptionsFromJSON(optionsJson);
            }

            return {
                challenge: base64UrlToUint8Array(data.challenge_b64url),
                rpId: data.rpId,
                allowCredentials: allowCredentials.map((cred) => ({
                    type: 'public-key',
                    id: base64UrlToUint8Array(cred.id),
                    transports: cred.transports
                })),
                userVerification: data.userVerification || 'required',
                timeout: data.timeout || 60000,
                hints: data.hints || ['client-device']
            };
        }

        async function fetchFreshChallenge() {
            const localCredId = getLocalDeviceCredentialId();
            const res = await postJsonWithCsrfRetry('{{ route("faceid.login.challenge") }}', {
                device_credential_id: localCredId
            });

            if (!res.ok) {
                throw new Error('Gagal menyiapkan sesi verifikasi biometrik.');
            }

            const data = await res.json();
            cachedChallenge = data;
            cachedChallengeAt = Date.now();

            const quickBar = document.getElementById('quick-biometric-bar');
            if (quickBar) {
                if (data.registered) {
                    quickBar.classList.remove('hidden');
                } else {
                    quickBar.classList.add('hidden');
                }
            }

            return data;
        }

        async function prefetchBiometricChallenge() {
            if (!window.PublicKeyCredential) return;

            let platformAvailable = false;
            try {
                if (typeof PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable === 'function') {
                    platformAvailable = await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
                } else {
                    platformAvailable = true;
                }
            } catch (e) {
                platformAvailable = true;
            }

            if (!platformAvailable) return;

            if (SERVER_DEVICE_BOUND || getLocalDeviceCredentialId()) {
                try {
                    await fetchFreshChallenge();
                } catch (e) {
                    cachedChallenge = null;
                }
            }
        }

        // Adapt UI labels based on platform (iPhone stays 100% Face ID, Android gets Sidik Jari)
        document.addEventListener('DOMContentLoaded', () => {
            if (!isIOS) {
                const bioLabel = getBiometricLabel();
                const keypadLabel = document.getElementById('face-id-keypad-label');
                if (keypadLabel) keypadLabel.textContent = bioLabel;
                const keypadIcon = document.getElementById('face-id-keypad-icon');
                if (keypadIcon) keypadIcon.innerHTML = fingerprintSvg;

                const quickLabel = document.getElementById('face-id-quick-label');
                if (quickLabel) quickLabel.textContent = 'Login dengan ' + bioLabel;
                const quickIcon = document.getElementById('face-id-quick-icon');
                if (quickIcon) quickIcon.innerHTML = fingerprintSvg.replace('w-5 h-5', 'w-4 h-4');

                const altLabel = document.getElementById('face-id-alt-label');
                if (altLabel) altLabel.textContent = 'Login dengan ' + bioLabel;
                const altIcon = document.getElementById('face-id-alt-icon');
                if (altIcon) altIcon.innerHTML = fingerprintSvg.replace('w-5 h-5', 'w-4 h-4 text-emerald-500');

                const subtitle = document.getElementById('lock-screen-subtitle');
                if (subtitle) subtitle.textContent = 'Masukkan 6-digit PIN atau pindai ' + bioLabel + ' untuk membuka';

                const backBtn = document.getElementById('back-to-pin-btn');
                if (backBtn) backBtn.textContent = '← Kembali ke PIN & ' + bioLabel;
            }

            // Pre-fetch single-device challenge so tapping Face ID launches the sensor instantaneously
            prefetchBiometricChallenge();
        });

        async function authenticateWithFaceId() {
            if (isBiometricBusy) return;

            const bioLabel = getBiometricLabel();

            if (!window.PublicKeyCredential) {
                setInlineFeedback(
                    !window.isSecureContext
                        ? bioLabel + ' memerlukan koneksi HTTPS yang aman. Gunakan PIN 6-Digit.'
                        : 'Browser ini tidak mendukung sensor ' + bioLabel + '. Gunakan PIN 6-Digit.',
                    'error'
                );
                return;
            }

            setBiometricButtonsBusy(true);

            try {
                // Use pre-fetched challenge immediately inside user tap gesture (critical for iOS Safari)
                let data = cachedChallenge;
                const isChallengeStale = !data || (Date.now() - cachedChallengeAt > CHALLENGE_TTL_MS);

                if (isChallengeStale) {
                    setInlineFeedback('Menyiapkan sensor ' + bioLabel + '...', 'info');
                    data = await fetchFreshChallenge();
                }

                // Consume cached challenge immediately so it cannot be reused
                cachedChallenge = null;
                cachedChallengeAt = 0;

                if (data.needs_upgrade) {
                    setInlineFeedback(
                        bioLabel + ' versi lama perlu diperbarui. Masuk dengan PIN lalu aktifkan ulang di Profil.',
                        'error'
                    );
                    setBiometricButtonsBusy(false);
                    return;
                }

                if (!data.registered || !data.allowCredentials || data.allowCredentials.length === 0) {
                    setInlineFeedback(
                        bioLabel + ' belum diaktifkan di perangkat ini. Masuk dengan PIN lalu aktifkan di menu Profil.',
                        'error'
                    );
                    setBiometricButtonsBusy(false);
                    return;
                }

                setInlineFeedback('Memindai ' + bioLabel + ' perangkat ini...', 'info');

                const publicKeyOptions = buildPublicKeyRequestOptions(data);

                let assertion;
                try {
                    assertion = await navigator.credentials.get({ publicKey: publicKeyOptions });
                } catch (webauthnErr) {
                    if (webauthnErr.name === 'NotAllowedError' || webauthnErr.name === 'AbortError') {
                        setInlineFeedback('Pemindaian ' + bioLabel + ' dibatalkan. Ketuk lagi atau masukkan PIN.', 'info');
                    } else if (webauthnErr.name === 'SecurityError') {
                        setInlineFeedback('Konfigurasi domain/HTTPS tidak sesuai untuk ' + bioLabel + '.', 'error');
                    } else {
                        setInlineFeedback('Gagal mengakses sensor ' + bioLabel + '. Silakan gunakan PIN 6-Digit.', 'error');
                    }
                    // Pre-fetch fresh challenge in background for next instant tap
                    prefetchBiometricChallenge();
                    setBiometricButtonsBusy(false);
                    return;
                }

                if (!assertion || !assertion.response) {
                    throw new Error('Respons sensor biometrik tidak lengkap.');
                }

                setInlineFeedback('Memverifikasi identitas...', 'info');

                const encoded = typeof assertion.toJSON === 'function' ? assertion.toJSON() : null;
                const credentialId = encoded?.id || assertion.id;
                const clientDataJson = encoded?.response?.clientDataJSON || bufferToBase64Url(assertion.response.clientDataJSON);
                const authenticatorData = encoded?.response?.authenticatorData || bufferToBase64Url(assertion.response.authenticatorData);
                const signature = encoded?.response?.signature || bufferToBase64Url(assertion.response.signature);

                const verifyRes = await postJsonWithCsrfRetry('{{ route("faceid.login.verify") }}', {
                    credential_id: credentialId,
                    client_data_json: clientDataJson,
                    authenticator_data: authenticatorData,
                    signature: signature
                });

                const result = await verifyRes.json();

                if (verifyRes.ok && result.success) {
                    try {
                        localStorage.setItem(DEVICE_BIO_STORAGE_KEY, result.credential_id || credentialId);
                    } catch (e) {}
                    setInlineFeedback(bioLabel + ' terverifikasi. Membuka SwanFlow...', 'success');
                    window.location.href = result.redirect || '/';
                    return;
                }

                if (verifyRes.status === 404) {
                    clearLocalDeviceCredentialId();
                    if (typeof PublicKeyCredential.signalUnknownCredential === 'function' && data.rpId) {
                        try {
                            await PublicKeyCredential.signalUnknownCredential({
                                rpId: data.rpId,
                                credentialId: credentialId
                            });
                        } catch (e) {}
                    }
                }

                setInlineFeedback(result.message || ('Verifikasi ' + bioLabel + ' gagal. Silakan gunakan PIN.'), 'error');
                prefetchBiometricChallenge();
            } catch (err) {
                setInlineFeedback(err.message || ('Terjadi kesalahan pada verifikasi ' + bioLabel + '.'), 'error');
                prefetchBiometricChallenge();
            } finally {
                setBiometricButtonsBusy(false);
            }
        }
    </script>
</body>
</html>
