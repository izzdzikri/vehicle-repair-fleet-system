@extends('layouts.guest')
@section('title', 'Forgot Password — Vehicle Repair System')

@section('content')

    <div class="mb-6 text-center">
        <img src="/images/logo-rounded.png" alt="Teraju Setia Enterprise"
            class="w-16 h-16 rounded-2xl mx-auto mb-3 shadow-xl border border-white/20 object-cover"
            style="box-shadow: 0 10px 30px rgba(0,0,0,0.4);">
        <h1 class="text-2xl font-bold text-white tracking-tight">Vehicle Repair System</h1>
        <p class="text-blue-300 text-sm mt-1">Teraju Setia Enterprise</p>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-8">
        <h2 class="text-xl font-bold text-gray-800 mb-1">Forgot Password</h2>
        <p class="text-sm text-gray-600 mb-6">Enter your email and we'll send you a reset link.</p>

        @if(session('success'))
        <div role="status" aria-live="polite" class="mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700">
            {{ session('success') }}
        </div>
        @endif
        @if($errors->any())
        <div role="alert" aria-live="assertive" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
            {{ $errors->first() }}
        </div>
        @endif

        <form method="POST" action="/forgot-password">
            @csrf
            <div class="mb-6">
                <label for="forgot-email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input id="forgot-email" type="email" name="email" value="{{ old('email') }}"
                    placeholder="you@example.com"
                    autocomplete="email" enterkeyhint="send"
                    @error('email') aria-invalid="true" aria-describedby="forgot-email-error" @enderror
                    class="w-full border border-gray-200 rounded-lg px-4 py-2.5 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                           bg-gray-50"
                    required autofocus>
                @error('email')
                <p id="forgot-email-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit"
                class="w-full bg-slate-900 text-white py-2.5 rounded-xl font-bold text-sm hover:bg-slate-800 transition shadow-md">
                Send Reset Link
            </button>
        </form>

        <p class="text-center text-sm text-gray-600 mt-5">
            <a href="/login" class="text-blue-600 font-medium hover:underline">← Back to Login</a>
        </p>
    </div>

    <p class="text-blue-400 text-xs mt-6 opacity-60">© 2026 Teraju Setia Enterprise</p>
@endsection