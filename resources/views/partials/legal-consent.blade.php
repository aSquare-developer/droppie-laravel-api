{{-- Shown on sign-in and registration: both the form and "Continue with Google" can create an account. --}}
@if (\App\Support\LegalPages::available())
    <p class="legal-consent">
        By creating an account you agree to the <a href="{{ route('terms') }}">Terms of Use</a>
        and acknowledge the <a href="{{ route('privacy') }}">Privacy Policy</a>.
    </p>
@endif
