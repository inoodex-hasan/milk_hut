@extends('layouts.landing')

@section('title', 'Sign In — ' . ($siteSettings['brand_name'] ?? 'InoManage'))

@section('content')
@vite('resources/css/app.css')
<div class="min-h-[82vh] flex items-center justify-center px-4 py-12 bg-slate-50">
  <div class="w-full max-w-md bg-white rounded-2xl border border-slate-200/80 shadow-xl shadow-slate-200/50 overflow-hidden">
    <div class="p-6 sm:p-8 border-b border-slate-100 bg-gradient-to-br from-slate-900 to-indigo-950 text-white">
      <div class="flex flex-col items-center text-center gap-2.5">
        @if(!empty($siteSettings['logo_url']))
          <img src="{{ $siteSettings['logo_url'] }}" alt="Logo" class="h-12 w-12 rounded-xl bg-white/10 p-1.5 object-contain">
        @else
          <div class="h-12 w-12 rounded-xl bg-indigo-500 flex items-center justify-center font-black text-xl">
            {{ strtoupper(substr($siteSettings['brand_name'] ?? 'I', 0, 1)) }}
          </div>
        @endif
        <div>
          <h1 class="text-lg font-extrabold tracking-tight">{{ $siteSettings['brand_name'] ?? 'InoManage' }}</h1>
          <p class="text-xs text-indigo-200 mt-0.5">{{ $siteSettings['brand_tagline'] ?? 'Inventory & ERP' }}</p>
        </div>
      </div>
    </div>

    <div class="p-6 sm:p-8">
      <h2 class="text-xl font-bold text-slate-900">Sign in to your account</h2>
      <p class="text-xs text-slate-500 mt-1 mb-6">Enter your email or phone number and password to continue.</p>

      @if (session('status'))
        <div class="mb-4 rounded-xl bg-emerald-50 border border-emerald-200 px-4 py-3 text-xs font-medium text-emerald-700">
          {{ session('status') }}
        </div>
      @endif

      @if ($errors->any())
        <div class="mb-4 rounded-xl bg-rose-50 border border-rose-200 px-4 py-3 text-xs font-medium text-rose-700">
          {{ $errors->first() }}
        </div>
      @endif

      <form method="POST" action="{{ route('login') }}" class="space-y-4" onsubmit="this.querySelector('button[type=submit]').disabled=true;">
        @csrf

        <div>
          <label for="email" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Email or Phone</label>
          <input
            id="email"
            type="text"
            name="email"
            value="{{ old('email') }}"
            required
            autofocus
            autocomplete="username"
            placeholder="admin@company.com"
            class="w-full rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
          />
        </div>

        <div>
          <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1.5">Password</label>
          <input
            id="password"
            type="password"
            name="password"
            required
            autocomplete="current-password"
            placeholder="••••••••"
            class="w-full rounded-xl border-slate-300 text-sm focus:border-indigo-500 focus:ring-indigo-500"
          />
        </div>

        <label class="flex items-center gap-2 cursor-pointer">
          <input type="checkbox" name="remember" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
          <span class="text-xs font-medium text-slate-600">Keep me signed in</span>
        </label>

        @if(config('services.turnstile.site_key'))
          <div class="pt-1">
            <div class="cf-turnstile" data-sitekey="{{ config('services.turnstile.site_key') }}" data-theme="light"></div>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
          </div>
        @endif

        <button
          type="submit"
          class="w-full py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-bold shadow-sm transition"
        >
          Sign In
        </button>
      </form>
    </div>
  </div>
</div>
@endsection
