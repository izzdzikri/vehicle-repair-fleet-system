@extends('layouts.guest')
@section('title', 'Reset Password — Vehicle Repair System')

@section('content')

    <div class="mb-6 text-center">
        <img src="/images/logo-rounded.png" alt="Teraju Setia Enterprise"
            class="w-16 h-16 rounded-2xl mx-auto mb-3 shadow-xl border border-white/20 object-cover"
            style="box-shadow: 0 10px 30px rgba(0,0,0,0.4);">
        <h1 class="text-2xl font-bold text-white tracking-tight">Vehicle Repair System</h1>
        <p class="text-blue-300 text-sm mt-1">Teraju Setia Enterprise</p>
    </div>

    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm mx-4 p-8">
        <h2 class="text-xl font-bold text-gray-800 mb-1">Reset Password</h2>
        <p class="text-sm text-gray-600 mb-6">Choose a new password for your account.</p>

        @if($errors->any())
        <div role="alert" aria-live="assertive" class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
            {{ $errors->first() }}
        </div>
        @endif

        <form method="POST" action="/reset-password">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <div class="mb-4">
                <label for="reset-email" class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                <input id="reset-email" type="email" name="email" value="{{ old('email', $email) }}"
                    autocomplete="email" enterkeyhint="next"
                    @error('email') aria-invalid="true" aria-describedby="reset-email-error" @enderror
                    class="w-full border border-gray-200 rounded-lg px-4 py-2.5 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                           bg-gray-50"
                    required autofocus>
                @error('email')
                <p id="reset-email-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="mb-4">
                <label for="reset-password" class="block text-sm font-medium text-gray-700 mb-1">New Password</label>
                <input id="reset-password" type="password" name="password"
                    placeholder="Min 6 characters"
                    autocomplete="new-password" enterkeyhint="next"
                    @error('password') aria-invalid="true" aria-describedby="reset-password-error" @enderror
                    class="w-full border border-gray-200 rounded-lg px-4 py-2.5 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                           bg-gray-50"
                    required>
                @error('password')
                <p id="reset-password-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="mb-6">
                <label for="reset-password-confirmation" class="block text-sm font-medium text-gray-700 mb-1">Confirm Password</label>
                <input id="reset-password-confirmation" type="password" name="password_confirmation"
                    placeholder="Repeat new password"
                    autocomplete="new-password" enterkeyhint="done"
                    @error('password_confirmation') aria-invalid="true" aria-describedby="reset-password-confirmation-error" @enderror
                    class="w-full border border-gray-200 rounded-lg px-4 py-2.5 text-sm
                           focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-transparent
                           bg-gray-50"
                    required>
                @error('password_confirmation')
                <p id="reset-password-confirmation-error" class="mt-1 text-xs font-medium text-rose-600" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <button type="submit"
                class="w-full bg-slate-900 text-white py-2.5 rounded-xl font-bold text-sm hover:bg-slate-800 transition shadow-md">
                Reset Password
            </button>
        </form>
    </div>

    <p class="text-blue-400 text-xs mt-6 opacity-60">© 2026 Teraju Setia Enterprise</p>
@endsection