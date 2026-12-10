@extends('layouts.app')

@section('title', 'Verify your email - Droppie')

@section('body')
    <main class="auth-shell">
        @include('partials.auth-visual')

        <section class="auth-card" aria-label="Verify your email">
            <div class="mobile-brand">
                <span class="brand-mark">D</span>
                <span class="brand-name">Droppie</span>
            </div>

            @include('partials.flash')

            <div class="auth-heading">
                <h2>Verify your email</h2>
                <p>We sent a link to <strong>{{ $email }}</strong>. Open it to start adding routes and reports. The link is valid for 60 minutes.</p>
            </div>

            <form method="POST" action="{{ route('verification.send') }}" class="stacked-form">
                @csrf
                <button class="primary-action" type="submit">Send a new link</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="auth-footnote">
                @csrf
                <button class="text-action" type="submit">Sign out</button>
            </form>
        </section>
    </main>
@endsection
