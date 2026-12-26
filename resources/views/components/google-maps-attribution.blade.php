{{--
    Google Maps attribution for addresses and distances shown without a Google map.
    The official logo files are used unchanged: grey on light backgrounds, white on dark ones.
    CSS shows one of the two for the chosen theme (data-theme) or the system theme (Auto); the
    hidden one is display: none, so screen readers announce "Google Maps" once.
    18px high, width from the file's own ratio, with the required clear space around it.
--}}
<div {{ $attributes->class('google-attribution') }} data-google-attribution>
    <img class="google-attribution-logo google-attribution-light" src="{{ asset('images/google-maps/GoogleMaps_Logo_Gray.svg') }}" alt="Google Maps" width="98" height="18">
    <img class="google-attribution-logo google-attribution-dark" src="{{ asset('images/google-maps/GoogleMaps_Logo_White.svg') }}" alt="Google Maps" width="98" height="18">
</div>
