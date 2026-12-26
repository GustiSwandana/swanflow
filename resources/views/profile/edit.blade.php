@extends('layouts.mobile')

@section('header_left')
    <div class="flex items-center gap-2.5">
        <a href="{{ route('dashboard') }}" class="min-w-[42px] min-h-[42px] w-10.5 h-10.5 flex items-center justify-center text-slate-700 dark:text-slate-200 rounded-[18px] liquid-glass border border-white/60 dark:border-white/10 ios-press transition-all shadow-xs" aria-label="Kembali ke Dashboard">
            <svg class="w-5 h-5 text-slate-800 dark:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5L8.25 12l7.5-7.5" />
            </svg>
        </a>
        <div class="flex flex-col">
            <h1 class="text-base sm:text-lg font-black text-slate-900 dark:text-white tracking-tight leading-tight">
                Profil Pengguna
            </h1>
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Pengaturan akun {{ $user->name }}</span>
        </div>
    </div>
@endsection

@section('content')
<div class="space-y-5 animate-swan-in">

    <!-- 1. USER OVERVIEW CARD (Apple Wallet Liquid Hero Card) -->
    <div class="relative overflow-hidden rounded-[32px] p-6 text-white shadow-2xl border border-white/20 dark:border-white/10 backdrop-blur-2xl bg-gradient-to-br from-slate-950 via-emerald-950/80 to-slate-950">
        <!-- Ambient Liquid Orbs -->
        <div class="absolute -top-14 -right-14 w-44 h-44 bg-emerald-500/20 rounded-full blur-3xl pointer-events-none animate-liquid-orb-1"></div>
        <div class="absolute -bottom-14 -left-14 w-44 h-44 bg-teal-500/15 rounded-full blur-3xl pointer-events-none animate-liquid-orb-2"></div>
        <!-- Specular Top Rim -->
        <div class="absolute inset-x-0 top-0 h-[1px] bg-gradient-to-r from-transparent via-white/50 to-transparent"></div>

        <div class="relative z-10 flex items-center gap-4">
            <div class="w-16 h-16 rounded-[22px] bg-gradient-to-tr from-slate-950 to-slate-800 text-emerald-400 font-black text-2xl flex items-center justify-center shadow-xl ring-4 ring-emerald-500/30 border border-white/20 shrink-0">
                GS
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <h2 class="text-base font-black text-white truncate">{{ $user->name }}</h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-[14px] text-[10px] font-black tracking-wide uppercase bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 backdrop-blur-md">
                        Owner
                    </span>
                </div>
                <p class="text-xs font-medium text-slate-300 truncate mt-0.5">{{ $user->email }}</p>
                <p class="text-[11px] font-semibold text-slate-400 mt-1 flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5" />
                    </svg>
                    Bergabung {{ $user->created_at ? $user->created_at->translatedFormat('F Y') : '2026' }}
                </p>
            </div>
        </div>

        <!-- Quick Stats Grid -->
        <div class="grid grid-cols-2 gap-3 mt-5 pt-4 border-t border-white/10">
            <div class="rounded-[20px] p-3 liquid-glass border border-white/20 dark:border-white/10 backdrop-blur-xl text-center shadow-xs">
                <span class="text-[10px] font-bold text-slate-300 uppercase tracking-wider block">Total Dompet</span>
                <span class="text-base font-black text-white block mt-0.5">{{ $walletsCount }} Akun</span>
            </div>
            <div class="rounded-[20px] p-3 liquid-glass border border-white/20 dark:border-white/10 backdrop-blur-xl text-center shadow-xs">
                <span class="text-[10px] font-bold text-slate-300 uppercase tracking-wider block">Total Transaksi</span>
                <span class="text-base font-black text-emerald-400 block mt-0.5">{{ $transactionsCount }} Catatan</span>
            </div>
        </div>
    </div>

    <!-- Pintasan SwanDrive di Profil -->
    <a href="{{ route('drive.index') }}" class="liquid-card rounded-[24px] p-4.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm hover:shadow-md backdrop-blur-2xl flex items-center justify-between group ios-press transition-all">
        <div class="flex items-center gap-3.5 min-w-0 pr-2">
            <div class="w-11 h-11 rounded-[18px] bg-teal-500/15 text-teal-600 dark:text-teal-400 flex items-center justify-center shrink-0 border border-teal-500/30 shadow-2xs">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.75V12A2.25 2.25 0 014.5 9.75h15A2.25 2.25 0 0121 12v.75m-8.69-6.44l-2.12-2.12a1.5 1.5 0 00-1.061-.44H4.5A2.25 2.25 0 002.25 6v12a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021 18V9.75" />
                </svg>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white truncate">SwanDrive Vault</h3>
                    <span class="text-[9px] font-black px-2 py-0.5 rounded-[10px] bg-teal-500/15 text-teal-700 dark:text-teal-300 border border-teal-400/30 shrink-0">Penyimpanan</span>
                </div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-0.5 truncate">Kelola berkas privat & portal terima file</p>
            </div>
        </div>
        <div class="w-9 h-9 rounded-[16px] liquid-glass border border-white/50 dark:border-white/10 text-slate-400 group-hover:text-teal-600 dark:group-hover:text-teal-400 flex items-center justify-center shrink-0 transition-colors shadow-2xs">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
            </svg>
        </div>
    </a>

    <!-- Pintasan Kategori Transaksi di Profil -->
    <a href="{{ route('categories.index') }}" class="liquid-card rounded-[24px] p-4.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm hover:shadow-md backdrop-blur-2xl flex items-center justify-between group ios-press transition-all">
        <div class="flex items-center gap-3.5 min-w-0 pr-2">
            <div class="w-11 h-11 rounded-[18px] bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 border border-amber-500/30 shadow-2xs">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z M6 6h.008v.008H6V6z"/>
                </svg>
            </div>
            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <h3 class="text-sm font-black text-slate-800 dark:text-white truncate">Kategori Transaksi</h3>
                    <span class="text-[9px] font-black px-2 py-0.5 rounded-[10px] bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-400/30 shrink-0">Master</span>
                </div>
                <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 mt-0.5 truncate">Kustomisasi pos belanja &amp; pendapatan</p>
            </div>
        </div>
        <div class="w-9 h-9 rounded-[16px] liquid-glass border border-white/50 dark:border-white/10 text-slate-400 group-hover:text-amber-600 dark:group-hover:text-amber-400 flex items-center justify-center shrink-0 transition-colors shadow-2xs">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5" />
            </svg>
        </div>
    </a>

    <!-- 2. FORM EDIT DATA PRIBADI -->
    <div class="liquid-card rounded-[26px] p-5.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm backdrop-blur-2xl transition-colors">
        <div class="flex items-center gap-3 mb-4 pb-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="w-9 h-9 rounded-[16px] bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 flex items-center justify-center shrink-0 shadow-2xs">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                </svg>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-900 dark:text-white">Informasi Pribadi</h3>
                <p class="text-[11px] font-semibold text-slate-400 dark:text-slate-500">Perbarui nama dan alamat email akun</p>
            </div>
        </div>

        <form action="{{ route('profile.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="name" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Nama Lengkap</label>
                <input id="name" 
                       type="text" 
                       name="name" 
                       value="{{ old('name', $user->name) }}" 
                       required 
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 backdrop-blur-md transition-all">
            </div>

            <div>
                <label for="email" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Alamat Email</label>
                <input id="email" 
                       type="email" 
                       name="email" 
                       value="{{ old('email', $user->email) }}" 
                       required 
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 backdrop-blur-md transition-all">
            </div>

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="whatsapp_number" class="block text-xs font-bold text-slate-600 dark:text-slate-300">Nomor WhatsApp Pribadi</label>
                    <span class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">Untuk Catat Otomatis</span>
                </div>
                <input id="whatsapp_number" 
                       type="text" 
                       name="whatsapp_number" 
                       value="{{ old('whatsapp_number', $user->whatsapp_number) }}" 
                       placeholder="Contoh: 081330039199"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 backdrop-blur-md transition-all">
                <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-1">Eksklusif hanya 1 nomor WhatsApp yang diizinkan mengakses bot SwanFlow; chat dari nomor lain akan langsung diabaikan.</p>
            </div>

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="fonnte_token" class="block text-xs font-bold text-slate-600 dark:text-slate-300">Token Fonnte (Device Token)</label>
                    <span class="text-[10px] font-bold text-amber-600 dark:text-amber-400">Kunci Kirim Balasan</span>
                </div>
                <input id="fonnte_token" 
                       type="text" 
                       name="fonnte_token" 
                       value="{{ old('fonnte_token', $user->fonnte_token) }}" 
                       placeholder="Contoh: xK3l9P0mZbq8..."
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-xs font-mono font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-emerald-500 focus:ring-2 focus:ring-emerald-500/20 backdrop-blur-md transition-all">
                <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400 mt-1">Salin Token ini dari menu <b>Device</b> di dashboard Fonnte Anda agar bot bisa membalas chat.</p>
            </div>

            <div class="pt-1">
                <button type="submit" class="w-full min-h-[46px] py-3 px-4 rounded-[20px] bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs shadow-lg shadow-emerald-600/30 ios-press active:scale-98 transition-all flex items-center justify-center gap-2 border border-white/20">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                    Simpan Perubahan Profil
                </button>
            </div>
        </form>
    </div>

    <!-- 2.5 INTEGRASI WHATSAPP BOT (Catat Transaksi Otomatis) -->
    <div class="liquid-card rounded-[26px] p-5.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm backdrop-blur-2xl transition-colors">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-[16px] bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 flex items-center justify-center shrink-0 shadow-2xs">
                    <!-- WhatsApp SVG Icon -->
                    <svg class="w-4.5 h-4.5 fill-current" viewBox="0 0 24 24">
                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">Bot WhatsApp SwanFlow</h3>
                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Kelola transaksi lengkap (CRUD &amp; transfer) lewat chat</p>
                </div>
            </div>
            @if(!empty($user->whatsapp_number))
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[14px] text-[10px] font-bold bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    Aktif (+{{ $user->whatsapp_number }})
                </span>
            @else
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-[14px] text-[10px] font-bold bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30">
                    Belum Terdaftar
                </span>
            @endif
        </div>

        <div class="space-y-3.5">
            <div>
                <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">URL Webhook Gateway (Fonnte / Meta)</label>
                <div class="flex items-center gap-2">
                    <input type="text" 
                           readonly 
                           value="{{ url('/api/webhook/whatsapp') }}" 
                           id="wa_webhook_url"
                           class="w-full min-h-[42px] px-3.5 py-2 bg-slate-100/90 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 rounded-[18px] text-xs font-mono font-medium text-slate-700 dark:text-slate-300 select-all focus:outline-hidden">
                    <button type="button" 
                            onclick="navigator.clipboard.writeText(document.getElementById('wa_webhook_url').value); alert('URL Webhook berhasil disalin!');"
                            class="min-h-[42px] px-3.5 rounded-[18px] liquid-glass border border-emerald-500/30 text-emerald-600 dark:text-emerald-400 font-bold text-xs shrink-0 flex items-center gap-1.5 ios-press hover:bg-emerald-500/10 transition-all">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 17.25v3.375c0 .621-.504 1.125-1.125 1.125h-9.75a1.125 1.125 0 01-1.125-1.125V7.875c0-.621.504-1.125 1.125-1.125H6.75a9.06 9.06 0 011.5.124m7.5 10.376h3.375c.621 0 1.125-.504 1.125-1.125V11.25c0-4.46-3.243-8.161-7.5-8.876a9.06 9.06 0 00-1.5-.124H9.375c-.621 0-1.125.504-1.125 1.125v3.5m7.5 10.375H9.375a1.125 1.125 0 01-1.125-1.125v-9.25m12 6.625v-1.875a3.375 3.375 0 00-3.375-3.375h-1.5a1.125 1.125 0 01-1.125-1.125v-1.5a3.375 3.375 0 00-3.375-3.375H9.75" />
                        </svg>
                        Salin
                    </button>
                </div>
            </div>

            <div class="rounded-[20px] p-3.5 bg-slate-50 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-700/60 text-xs text-slate-600 dark:text-slate-300 space-y-2">
                <span class="font-bold text-slate-800 dark:text-white flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                    </svg>
                    Cara Menghubungkan Fonnte (2 Menit):
                </span>
                <ol class="list-decimal list-inside space-y-1 text-[11px] leading-relaxed text-slate-500 dark:text-slate-400 font-medium">
                    <li>Buka <a href="https://fonnte.com" target="_blank" class="text-emerald-600 dark:text-emerald-400 underline font-semibold">fonnte.com</a> lalu scan QR code WhatsApp perangkat Anda.</li>
                    <li>Di menu <b>Webhook</b> Fonnte, paste URL webhook di atas.</li>
                    <li>Pastikan nomor WhatsApp Anda di form profil di atas sudah terisi dan tersimpan.</li>
                    <li>Kirim chat ke nomor bot atau ketik <code class="font-mono text-emerald-600 dark:text-emerald-400">bantuan</code> untuk panduan lengkap.</li>
                </ol>
                <div class="pt-2 mt-2 border-t border-slate-200/70 dark:border-slate-700/70 space-y-1.5">
                    <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200">Contoh Perintah CRUD Transaksi:</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5 text-[11px] text-slate-600 dark:text-slate-300">
                        <div><span class="font-bold text-emerald-700 dark:text-emerald-400">Tambah:</span> <code class="font-mono">kopi 25rb bca</code></div>
                        <div><span class="font-bold text-sky-700 dark:text-sky-400">Transfer:</span> <code class="font-mono">transfer 500rb bca ke gopay</code></div>
                        <div><span class="font-bold text-teal-700 dark:text-teal-400">Lihat/Cari:</span> <code class="font-mono">list</code>, <code class="font-mono">cari kopi</code>, <code class="font-mono">#12</code></div>
                        <div><span class="font-bold text-amber-700 dark:text-amber-400">Edit:</span> <code class="font-mono">edit terakhir 30rb gopay</code></div>
                        <div><span class="font-bold text-rose-700 dark:text-rose-400">Hapus:</span> <code class="font-mono">hapus #12</code> atau <code class="font-mono">undo</code></div>
                        <div><span class="font-bold text-slate-700 dark:text-slate-200">Ringkasan:</span> <code class="font-mono">saldo</code>, <code class="font-mono">rekap bulan ini</code></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. FORM GANTI PASSWORD -->
    <div class="liquid-card rounded-[26px] p-5.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm backdrop-blur-2xl transition-colors">
        <div class="flex items-center gap-3 mb-4 pb-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="w-9 h-9 rounded-[16px] bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30 flex items-center justify-center shrink-0 shadow-2xs">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                </svg>
            </div>
            <div>
                <h3 class="text-sm font-black text-slate-900 dark:text-white">Keamanan Akun</h3>
                <p class="text-[11px] font-semibold text-slate-400 dark:text-slate-500">Perbarui kata sandi login akun Anda</p>
            </div>
        </div>

        <form action="{{ route('profile.password.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Password Saat Ini</label>
                <input id="current_password" 
                       type="password" 
                       name="current_password" 
                       required 
                       placeholder="••••••••"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 backdrop-blur-md transition-all">
            </div>

            <div>
                <label for="new_password" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Password Baru</label>
                <input id="new_password" 
                       type="password" 
                       name="password" 
                       required 
                       placeholder="Minimal 6 karakter"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 backdrop-blur-md transition-all">
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Ulangi Password Baru</label>
                <input id="password_confirmation" 
                       type="password" 
                       name="password_confirmation" 
                       required 
                       placeholder="Ketik ulang password baru"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:outline-hidden focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 backdrop-blur-md transition-all">
            </div>

            <div class="pt-1">
                <button type="submit" class="w-full min-h-[46px] py-3 px-4 rounded-[20px] bg-gradient-to-r from-slate-800 to-slate-900 dark:from-slate-700 dark:to-slate-800 hover:from-slate-700 hover:to-slate-800 text-white font-black text-xs shadow-lg ios-press active:scale-98 transition-all flex items-center justify-center gap-2 border border-white/10">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 10-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 002.25-2.25v-6.75a2.25 2.25 0 00-2.25-2.25H6.75a2.25 2.25 0 00-2.25 2.25v6.75a2.25 2.25 0 002.25 2.25z" />
                    </svg>
                    Perbarui Password
                </button>
            </div>
        </form>
    </div>

    <!-- 4. SECTION PIN KEAMANAN 6-DIGIT (M-BANKING QUICK ACCESS) -->
    <div class="liquid-card rounded-[26px] p-5.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm backdrop-blur-2xl transition-colors">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-[16px] bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-500/30 flex items-center justify-center shrink-0 shadow-2xs">
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.864 4.243A7.5 7.5 0 0119.5 10.5c0 2.92-.556 5.709-1.568 8.258M5.25 10.5a7.48 7.48 0 011.05-3.83m-1.393 1.957A8.966 8.966 0 003.75 10.5c0 4.12 2.766 7.6 6.578 8.742m2.422.258a9.022 9.022 0 01-4.25-.975M9 10.5a3 3 0 116 0 3 3 0 01-6 0z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">PIN Kunci Cepat (6-Digit)</h3>
                    <p class="text-[11px] font-semibold text-slate-400 dark:text-slate-500">PIN numerik ala M-Banking untuk membuka aplikasi</p>
                </div>
            </div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-[14px] text-[10px] font-black {{ $user->hasPin() ? 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-500/30' : 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30' }}">
                {{ $user->hasPin() ? 'Aktif (6-Digit)' : 'Belum Diatur' }}
            </span>
        </div>

        <form action="{{ route('profile.pin.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            @if($user->hasPin())
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label id="pin_verify_label" for="current_pin" class="block text-xs font-bold text-slate-600 dark:text-slate-300">PIN Saat Ini</label>
                        <button type="button" onclick="togglePinVerifyMethod()" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer">
                            <span id="toggle_verify_text">Lupa PIN? Pakai Password</span>
                        </button>
                    </div>

                    <div id="verify_by_pin_container">
                        <input id="current_pin" 
                               type="password" 
                               inputmode="numeric" 
                               pattern="[0-9]*" 
                               maxlength="6" 
                               name="current_pin" 
                               required 
                               placeholder="•••••• (Default: 123456)"
                               class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-base font-black text-center text-slate-900 dark:text-white tracking-widest focus:outline-hidden focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 backdrop-blur-md transition-all">
                        @error('current_pin')
                            <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div id="verify_by_password_container" class="hidden">
                        <input id="account_password" 
                               type="password" 
                               name="account_password" 
                               placeholder="Masukkan password akun login Anda"
                               class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-sm font-semibold text-slate-900 dark:text-white focus:outline-hidden focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 backdrop-blur-md transition-all">
                        @error('account_password')
                            <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            @endif

            <div>
                <label for="profile_pin" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">PIN Baru (6 Digit Angka)</label>
                <input id="profile_pin" 
                       type="password" 
                       inputmode="numeric" 
                       pattern="[0-9]*" 
                       maxlength="6" 
                       name="pin" 
                       required 
                       placeholder="Contoh: 829104"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-base font-black text-center text-slate-900 dark:text-white tracking-widest focus:outline-hidden focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 backdrop-blur-md transition-all">
                @error('pin')
                    <p class="text-rose-500 text-[11px] font-semibold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="profile_pin_confirmation" class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1.5">Ulangi PIN Baru</label>
                <input id="profile_pin_confirmation" 
                       type="password" 
                       inputmode="numeric" 
                       pattern="[0-9]*" 
                       maxlength="6" 
                       name="pin_confirmation" 
                       required 
                       placeholder="Ketik ulang 6 digit PIN baru"
                       class="w-full min-h-[46px] px-4 py-2.5 bg-slate-100/80 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 rounded-[20px] text-base font-black text-center text-slate-900 dark:text-white tracking-widest focus:outline-hidden focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 backdrop-blur-md transition-all">
            </div>

            <div class="p-3.5 bg-indigo-50/70 dark:bg-indigo-950/30 border border-indigo-200/60 dark:border-indigo-900/50 rounded-[20px] text-[11px] font-medium text-slate-600 dark:text-slate-300 flex items-start gap-2.5 backdrop-blur-md">
                <svg class="w-4.5 h-4.5 text-indigo-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 011.063.852l-.708 2.836a.75.75 0 001.063.853l.041-.021M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9-3.75h.008v.008H12V8.25z" />
                </svg>
                <span>PIN ini digunakan di Layar Kunci Keamanan saat membuka aplikasi SwanFlow di smartphone atau browser Anda.</span>
            </div>

            <div class="pt-1">
                <button type="submit" class="w-full min-h-[46px] py-3 px-4 rounded-[20px] bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 text-white font-black text-xs shadow-lg shadow-indigo-600/30 ios-press active:scale-98 transition-all flex items-center justify-center gap-2 border border-white/20">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.5">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                    </svg>
                    Simpan PIN Keamanan Baru
                </button>
            </div>
        </form>
    </div>

    <!-- 5. SECTION FACE ID / BIOMETRIK (PURE M-BANKING DEVICE LOGIN) -->
    <div class="liquid-card rounded-[26px] p-5.5 bg-white/80 dark:bg-slate-900/75 border border-white/60 dark:border-white/10 shadow-sm backdrop-blur-2xl transition-colors">
        <div class="flex items-center justify-between mb-4 pb-3 border-b border-slate-100 dark:border-slate-800/80">
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-[16px] bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 flex items-center justify-center shrink-0 shadow-2xs">
                    <svg aria-hidden="true" class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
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
                <div>
                    <h3 class="text-sm font-black text-slate-900 dark:text-white">Login Face ID / Biometrik</h3>
                    <p id="face-id-profile-sub" class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Masuk cepat langsung dari perangkat ini seperti m-banking</p>
                </div>
            </div>
            @if(($currentDeviceBiometric ?? null) && $currentDeviceBiometric->hasCryptographicKey())
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-[14px] text-[10px] font-black bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-500/30 shrink-0">
                    Aktif di HP Ini
                </span>
            @elseif(($currentDeviceBiometric ?? null))
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-[14px] text-[10px] font-black bg-amber-500/15 text-amber-600 dark:text-amber-400 border border-amber-500/30 shrink-0">
                    Perlu Perbarui
                </span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-[14px] text-[10px] font-black bg-slate-100 dark:bg-slate-800 text-slate-500 shrink-0">
                    Belum Aktif
                </span>
            @endif
        </div>

        <!-- M-Banking Device-Bound Security Info -->
        <div class="p-3.5 mb-4 bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200/70 dark:border-emerald-900/50 rounded-[20px] text-[11px] font-medium text-slate-600 dark:text-slate-300 leading-relaxed">
            Login Face ID terikat khusus pada sensor biometrik lokal perangkat ini dengan verifikasi kriptografi penuh (tidak menggunakan autofill passkey lintas perangkat).
        </div>

        <!-- Registered Devices List -->
        @if($biometricCredentials->isNotEmpty())
            <div class="space-y-2 mb-4">
                <span class="text-[10px] font-black text-slate-500 dark:text-slate-400 block uppercase tracking-wider">Perangkat Terdaftar:</span>
                @foreach($biometricCredentials as $cred)
                    @php
                        $isThisDevice = isset($currentDeviceBiometric) && $currentDeviceBiometric && $currentDeviceBiometric->id === $cred->id;
                        $isLegacyKey = ! $cred->hasCryptographicKey();
                    @endphp
                    <div class="flex items-center justify-between p-3.5 rounded-[20px] bg-slate-100/70 dark:bg-slate-800/60 border {{ $isThisDevice ? 'border-emerald-500/40' : 'border-slate-200/80 dark:border-slate-700/80' }} text-xs backdrop-blur-md">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-8 h-8 rounded-[14px] bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 border border-emerald-500/20">
                                <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                    <rect x="5" y="2" width="14" height="20" rx="3" ry="3"/>
                                    <line x1="12" y1="18" x2="12.01" y2="18"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="font-bold text-slate-900 dark:text-slate-100 truncate">{{ $cred->device_name }}</span>
                                    @if($isThisDevice)
                                        <span class="text-[9px] font-black px-1.5 py-0.5 rounded-md bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/30">Perangkat Ini</span>
                                    @endif
                                    @if($isLegacyKey)
                                        <span class="text-[9px] font-black px-1.5 py-0.5 rounded-md bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/30">Versi Lama</span>
                                    @endif
                                </div>
                                <span class="text-[10px] font-medium text-slate-500 dark:text-slate-400 block">Terakhir dipakai: {{ $cred->last_used_at ? $cred->last_used_at->diffForHumans() : 'Belum pernah' }}</span>
                            </div>
                        </div>
                        <form action="{{ route('faceid.destroy', $cred) }}" method="POST" onsubmit="return confirmRemoveBiometric('{{ $cred->credential_id }}')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" aria-label="Nonaktifkan Face ID di {{ $cred->device_name }}" class="min-w-[44px] min-h-[44px] w-10 h-10 rounded-[14px] flex items-center justify-center text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-500/10 active:scale-95 transition-all cursor-pointer">
                                <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0"/>
                                </svg>
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Activate / Refresh Face ID Button -->
        <div>
            <button type="button"
                    id="btn-register-face-id"
                    onclick="registerFaceId()"
                    class="w-full min-h-[46px] py-3 px-4 rounded-[20px] bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white font-black text-xs shadow-lg shadow-emerald-600/30 ios-press active:scale-98 transition-all flex items-center justify-center gap-2 border border-white/20 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                <svg aria-hidden="true" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 8V6a2 2 0 0 1 2-2h2" />
                    <path d="M4 16v2a2 2 0 0 0 2 2h2" />
                    <path d="M16 4h2a2 2 0 0 1 2 2v2" />
                    <path d="M16 20h2a2 2 0 0 0 2-2v-2" />
                    <path d="M9 10h.01" />
                    <path d="M15 10h.01" />
                    <path d="M9.5 15a3.5 3.5 0 0 0 5 0" />
                    <path d="M12 11v2" />
                </svg>
                <span id="btn-register-face-text">
                    {{ ($currentDeviceBiometric ?? null) && $currentDeviceBiometric->hasCryptographicKey() ? 'Perbarui Face ID di Perangkat Ini' : 'Aktifkan Login Face ID di Perangkat Ini' }}
                </span>
            </button>
            <p id="face-id-register-feedback" role="status" aria-live="polite" class="text-[11px] font-semibold text-center text-slate-500 dark:text-slate-400 mt-2 hidden"></p>
        </div>
    </div>

    <!-- 6. LOGOUT BUTTON -->
    <div class="pt-2">
        <form action="{{ route('logout') }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin keluar dari SwanFlow?')">
            @csrf
            <button type="submit" class="w-full min-h-[50px] py-3.5 px-4 rounded-[22px] bg-rose-500/10 hover:bg-rose-500/15 dark:bg-rose-950/40 dark:hover:bg-rose-900/50 text-rose-600 dark:text-rose-400 font-black text-xs border border-rose-500/30 shadow-xs ios-press active:scale-98 transition-all flex items-center justify-center gap-2 backdrop-blur-md">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15m3 0l3-3m0 0l-3-3m3 3H9" />
                </svg>
                Keluar dari Akun
            </button>
        </form>
    </div>

    <!-- 7. TENTANG APLIKASI & KREDIT PENGEMBANG -->
    <div class="text-center pt-4 pb-2 space-y-1.5">
        <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-slate-100 dark:bg-slate-900 border border-slate-200/80 dark:border-white/10 text-[11px] font-bold text-slate-500 dark:text-slate-400 shadow-2xs">
            <span>SwanFlow &copy; {{ date('Y') }}</span>
            <span>•</span>
            <span>Dibuat oleh <strong class="text-slate-800 dark:text-slate-200 font-black">Gusti Swandana</strong></span>
        </div>
        <p class="text-[10px] text-slate-400 dark:text-slate-500 font-medium">
            Personal Financial Tracker &amp; Cloud Vault &bull; Crafted with precision
        </p>
    </div>

</div>

<script>
    const DEVICE_BIO_STORAGE_KEY = 'swanflow_device_bio_id';
    const HAS_CURRENT_DEVICE_BIO = {{ (($currentDeviceBiometric ?? null) && $currentDeviceBiometric->hasCryptographicKey()) ? 'true' : 'false' }};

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

    const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isAndroid = /Android/.test(navigator.userAgent);

    function confirmRemoveBiometric(credentialId) {
        if (!confirm('Nonaktifkan login biometrik pada perangkat ini?')) {
            return false;
        }
        try {
            if (localStorage.getItem(DEVICE_BIO_STORAGE_KEY) === credentialId) {
                localStorage.removeItem(DEVICE_BIO_STORAGE_KEY);
            }
        } catch (e) {}
        return true;
    }

    function setRegisterFeedback(text, tone = 'info') {
        const feedback = document.getElementById('face-id-register-feedback');
        if (!feedback) return;
        feedback.classList.remove('hidden', 'text-rose-500', 'text-emerald-600', 'dark:text-emerald-400', 'text-slate-500', 'dark:text-slate-400');
        if (tone === 'error') {
            feedback.classList.add('text-rose-500');
        } else if (tone === 'success') {
            feedback.classList.add('text-emerald-600', 'dark:text-emerald-400');
        } else {
            feedback.classList.add('text-slate-500', 'dark:text-slate-400');
        }
        feedback.textContent = text;
    }

    document.addEventListener('DOMContentLoaded', async () => {
        const btn = document.getElementById('btn-register-face-id');
        const btnText = document.getElementById('btn-register-face-text');
        const subText = document.getElementById('face-id-profile-sub');

        if (!isIOS) {
            if (btnText) {
                btnText.textContent = HAS_CURRENT_DEVICE_BIO
                    ? (isAndroid ? 'Perbarui Sidik Jari di Android Ini' : 'Perbarui Login Biometrik di Perangkat Ini')
                    : (isAndroid ? 'Aktifkan Login Sidik Jari di Android Ini' : 'Aktifkan Login Biometrik di Perangkat Ini');
            }
            if (subText) {
                subText.textContent = isAndroid
                    ? 'Masuk cepat langsung dengan sensor sidik jari Android seperti m-banking'
                    : 'Masuk cepat langsung dengan sensor biometrik perangkat ini';
            }
        }

        // Gate button gracefully if browser/device lacks a local biometric hardware sensor
        if (!window.PublicKeyCredential || !window.isSecureContext) {
            if (btn) btn.disabled = true;
            setRegisterFeedback(
                !window.isSecureContext
                    ? 'Login biometrik memerlukan koneksi HTTPS yang aman.'
                    : 'Browser ini tidak mendukung sensor biometrik lokal.',
                'error'
            );
            return;
        }

        try {
            if (typeof PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable === 'function') {
                const available = await PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable();
                if (!available && btn) {
                    btn.disabled = true;
                    setRegisterFeedback('Perangkat ini tidak memiliki sensor Face ID / Sidik Jari aktif.', 'info');
                }
            }
        } catch (e) {}
    });

    function buildCreationOptions(data) {
        const optionsJson = {
            challenge: data.challenge_b64url,
            rp: data.rp,
            user: {
                id: data.user.id_b64url,
                name: data.user.name,
                displayName: data.user.displayName
            },
            pubKeyCredParams: data.pubKeyCredParams || [
                { type: 'public-key', alg: -7 },
                { type: 'public-key', alg: -257 }
            ],
            excludeCredentials: (data.excludeCredentials || []).map((cred) => ({
                type: 'public-key',
                id: cred.id,
                transports: Array.isArray(cred.transports) && cred.transports.length > 0 ? cred.transports : ['internal']
            })),
            authenticatorSelection: data.authenticatorSelection || {
                authenticatorAttachment: 'platform',
                residentKey: 'discouraged',
                requireResidentKey: false,
                userVerification: 'required'
            },
            hints: data.hints || ['client-device'],
            attestation: data.attestation || 'none',
            timeout: data.timeout || 60000
        };

        if (typeof PublicKeyCredential !== 'undefined' && typeof PublicKeyCredential.parseCreationOptionsFromJSON === 'function') {
            return PublicKeyCredential.parseCreationOptionsFromJSON(optionsJson);
        }

        return {
            challenge: base64UrlToUint8Array(optionsJson.challenge),
            rp: optionsJson.rp,
            user: {
                id: base64UrlToUint8Array(optionsJson.user.id),
                name: optionsJson.user.name,
                displayName: optionsJson.user.displayName
            },
            pubKeyCredParams: optionsJson.pubKeyCredParams,
            excludeCredentials: optionsJson.excludeCredentials.map((cred) => ({
                type: 'public-key',
                id: base64UrlToUint8Array(cred.id),
                transports: cred.transports
            })),
            authenticatorSelection: optionsJson.authenticatorSelection,
            hints: optionsJson.hints,
            attestation: optionsJson.attestation,
            timeout: optionsJson.timeout
        };
    }

    async function registerFaceId() {
        const btn = document.getElementById('btn-register-face-id');
        const bioLabel = isIOS ? 'Face ID' : (isAndroid ? 'Sidik Jari' : 'Biometrik');

        if (!window.PublicKeyCredential) {
            setRegisterFeedback(
                !window.isSecureContext
                    ? 'Sensor biometrik dinonaktifkan browser karena web dibuka via HTTP biasa (bukan HTTPS).'
                    : 'Browser ini tidak mendukung sensor biometrik lokal.',
                'error'
            );
            return;
        }

        if (btn) btn.disabled = true;
        setRegisterFeedback('Menyiapkan aktivasi ' + bioLabel + ' untuk perangkat ini...', 'info');

        let data;
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const res = await fetch('{{ route("faceid.register.challenge") }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                }
            });

            if (!res.ok) {
                throw new Error('Gagal mendapatkan sesi aktivasi biometrik.');
            }

            data = await res.json();
        } catch (err) {
            setRegisterFeedback(err.message || 'Gagal menghubungi server.', 'error');
            if (btn) btn.disabled = false;
            return;
        }

        setRegisterFeedback(
            isIOS
                ? 'Pindai wajah Anda saat sensor Face ID iPhone muncul...'
                : (isAndroid ? 'Sentuh sensor sidik jari atau biometrik Android Anda...' : 'Selesaikan verifikasi biometrik perangkat Anda...'),
            'info'
        );

        let credential;
        try {
            const publicKey = buildCreationOptions(data);
            credential = await navigator.credentials.create({ publicKey });
        } catch (err) {
            if (err.name === 'InvalidStateError') {
                setRegisterFeedback(bioLabel + ' perangkat ini sudah terdaftar sebelumnya. Hapus entri lama terlebih dahulu jika ingin mendaftar ulang.', 'error');
            } else if (err.name === 'NotAllowedError' || err.name === 'AbortError') {
                setRegisterFeedback('Aktivasi ' + bioLabel + ' dibatalkan atau waktu habis.', 'info');
            } else if (err.name === 'SecurityError') {
                setRegisterFeedback('Domain atau HTTPS tidak valid untuk sensor biometrik.', 'error');
            } else {
                setRegisterFeedback(err.message || ('Terjadi kesalahan pada aktivasi ' + bioLabel + '.'), 'error');
            }
            if (btn) btn.disabled = false;
            return;
        }

        if (!credential || !credential.response) {
            setRegisterFeedback('Respons biometrik perangkat tidak lengkap.', 'error');
            if (btn) btn.disabled = false;
            return;
        }

        setRegisterFeedback('Memverifikasi kunci keamanan perangkat...', 'info');

        const encoded = typeof credential.toJSON === 'function' ? credential.toJSON() : null;
        const credentialId = encoded?.id || credential.id;
        const clientDataJson = encoded?.response?.clientDataJSON || bufferToBase64Url(credential.response.clientDataJSON);
        const attestationObject = encoded?.response?.attestationObject
            || (credential.response.attestationObject ? bufferToBase64Url(credential.response.attestationObject) : null);

        let fallbackPublicKey = null;
        let fallbackAlg = -7;
        try {
            if (typeof credential.response.getPublicKey === 'function') {
                const spki = credential.response.getPublicKey();
                if (spki) fallbackPublicKey = bufferToBase64Url(spki);
            }
            if (typeof credential.response.getPublicKeyAlgorithm === 'function') {
                const alg = credential.response.getPublicKeyAlgorithm();
                if (typeof alg === 'number') fallbackAlg = alg;
            }
        } catch (e) {}

        let transports = ['internal'];
        try {
            if (typeof credential.response.getTransports === 'function') {
                const detected = credential.response.getTransports();
                if (Array.isArray(detected) && detected.length > 0) {
                    transports = detected;
                }
            }
        } catch (e) {}

        let deviceName = 'Perangkat Biometrik';
        if (isIOS) {
            deviceName = /iPad/.test(navigator.userAgent) ? 'iPad (Face ID / Touch ID)' : 'iPhone (Face ID)';
        } else if (isAndroid) {
            deviceName = 'Android (Sidik Jari / Biometrik)';
        } else if (/Mac/.test(navigator.platform)) {
            deviceName = 'Mac (Touch ID)';
        } else if (/Win/.test(navigator.platform)) {
            deviceName = 'Windows (Hello)';
        }

        // Segregated server verification try/catch with Signal API cleanup on server failure
        try {
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
            const verifyRes = await fetch('{{ route("faceid.register.verify") }}', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: JSON.stringify({
                    credential_id: credentialId,
                    device_name: deviceName,
                    client_data_json: clientDataJson,
                    attestation_object: attestationObject,
                    public_key: fallbackPublicKey,
                    public_key_alg: fallbackAlg,
                    transports: transports
                })
            });

            const result = await verifyRes.json();

            if (verifyRes.ok && result.success) {
                try {
                    localStorage.setItem(DEVICE_BIO_STORAGE_KEY, result.credential_id || credentialId);
                } catch (e) {}
                setRegisterFeedback('Berhasil! Login ' + bioLabel + ' kini aktif khusus di perangkat ini.', 'success');
                setTimeout(() => window.location.reload(), 900);
                return;
            }

            if (typeof PublicKeyCredential.signalUnknownCredential === 'function' && data?.rp?.id) {
                try {
                    await PublicKeyCredential.signalUnknownCredential({
                        rpId: data.rp.id,
                        credentialId: credentialId
                    });
                } catch (e) {}
            }

            setRegisterFeedback(result.message || 'Gagal menyimpan kredensial biometrik.', 'error');
        } catch (serverErr) {
            if (typeof PublicKeyCredential.signalUnknownCredential === 'function' && data?.rp?.id) {
                try {
                    await PublicKeyCredential.signalUnknownCredential({
                        rpId: data.rp.id,
                        credentialId: credentialId
                    });
                } catch (e) {}
            }
            setRegisterFeedback('Koneksi ke server terputus saat memverifikasi biometrik.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    function togglePinVerifyMethod() {
        const pinContainer = document.getElementById('verify_by_pin_container');
        const passContainer = document.getElementById('verify_by_password_container');
        const pinInput = document.getElementById('current_pin');
        const passInput = document.getElementById('account_password');
        const label = document.getElementById('pin_verify_label');
        const toggleText = document.getElementById('toggle_verify_text');

        if (!pinContainer || !passContainer) return;

        if (pinContainer.classList.contains('hidden')) {
            // Switch back to PIN
            pinContainer.classList.remove('hidden');
            passContainer.classList.add('hidden');
            if (pinInput) pinInput.setAttribute('required', 'required');
            if (passInput) {
                passInput.removeAttribute('required');
                passInput.value = '';
            }
            if (label) label.textContent = 'PIN Saat Ini';
            if (toggleText) toggleText.textContent = 'Lupa PIN? Pakai Password';
        } else {
            // Switch to Password
            pinContainer.classList.add('hidden');
            passContainer.classList.remove('hidden');
            if (pinInput) {
                pinInput.removeAttribute('required');
                pinInput.value = '';
            }
            if (passInput) passInput.setAttribute('required', 'required');
            if (label) label.textContent = 'Password Akun Anda';
            if (toggleText) toggleText.textContent = 'Pakai PIN Saat Ini';
        }
    }
</script>
@endsection

