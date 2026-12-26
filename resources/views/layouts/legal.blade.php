@extends('layouts.app')

{{-- A plain reading layout for long texts (Terms of Use, Privacy Policy). --}}
@section('body')
    <main class="legal-shell">
        <header class="legal-header">
            <a class="brand-row compact" href="{{ auth()->check() ? route('dashboard') : route('login') }}">
                <span class="brand-mark">D</span>
                <span class="brand-name">Droppie</span>
            </a>
            <a class="text-action" href="{{ auth()->check() ? route('dashboard') : route('login') }}">
                {{ auth()->check() ? 'Back to Droppie' : 'Sign in' }}
            </a>
        </header>

        <article class="legal-document">
            <h1>@yield('heading')</h1>
            <p class="legal-meta">Effective from {{ $legal['effective_date'] ?? 'Not configured (LEGAL_EFFECTIVE_DATE)' }}</p>

            @if ($missing !== [])
                <p class="legal-draft" role="note">
                    Draft: set {{ implode(', ', $missing) }} in the environment. In production this page answers 404 until they are set.
                </p>
            @endif

            @yield('document')
        </article>
    </main>
@endsection
