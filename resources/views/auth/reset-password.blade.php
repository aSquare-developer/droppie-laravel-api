@extends('layouts.app')

@section('title', 'Choose a new password - Droppie')

@section('body')
    <main class="auth-shell">
        @include('partials.auth-visual')

        <section class="auth-card" aria-label="Choose a new password">
            <div class="mobile-brand">
                <span class="brand-mark">D</span>
                <span class="brand-name">Droppie</span>
            </div>

            @include('partials.flash')

            <div class="auth-heading">
                <h2>Choose a new password</h2>
                <p>At least 10 characters with letters and numbers. You will be signed out on all other devices.</p>
            </div>

            <form method="POST" action="{{ route('password.update') }}" class="stacked-form">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <label>
                    <span>Email</span>
                    <input name="email" type="email" autocomplete="email" value="{{ old('email', $email) }}" required>
                </label>
                <label>
                    <span>New password</span>
                    <input name="password" type="password" autocomplete="new-password" required minlength="10" autofocus>
                </label>
                <label>
                    <span>Repeat new password</span>
                    <input name="password_confirmation" type="password" autocomplete="new-password" required minlength="10">
                </label>
                <button class="primary-action" type="submit">Save new password</button>
            </form>

            <p class="auth-footnote"><a class="text-action" href="{{ route('login') }}">Back to sign in</a></p>
        </section>
    </main>
@endsection
