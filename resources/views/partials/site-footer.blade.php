{{-- On every web page; hidden while the legal pages are not published (App\Support\LegalPages). --}}
@if (\App\Support\LegalPages::available())
    <footer class="site-footer">
        <nav aria-label="Legal">
            <a href="{{ route('terms') }}">Terms of Use</a>
            <span aria-hidden="true">&middot;</span>
            <a href="{{ route('privacy') }}">Privacy Policy</a>
        </nav>
    </footer>
@endif
