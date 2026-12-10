@extends('layouts.app')

@section('title', 'Forgot password - Droppie')

@section('body')
    <main class="auth-shell">
        @include('partials.auth-visual')

        <section class="auth-card" aria-label="Forgot password">
            <div class="mobile-brand">
                <span class="brand-mark">D</span>
                <span class="brand-name">Droppie</span>
            </div>

            @include('partials.flash')

            <div class="auth-heading">
                <h2>Forgot your password?</h2>
                <p>Enter the email you sign in with and we will send you a link to choose a new password.</p>
            </div>

            <form method="POST" action="{{ route('password.email') }}" class="stacked-form">
                @csrf
                <label>
                    <span>Email</span>
                    <input name="email" type="email" autocomplete="email" value="{{ old('email') }}" required autofocus>
                </label>
                <button class="primary-action" type="submit">Send reset link</button>
            </form>

            <p class="auth-footnote"><a class="text-action" href="{{ route('login') }}">Back to sign in</a></p>
        </section>
    </main>
@endsection
