@extends('layouts.legal')

@section('title', 'Terms of Use - Droppie')
@section('heading', 'Terms of Use')

@section('document')
    @php
        $operator = $legal['operator_name'] ?? 'Not configured (LEGAL_OPERATOR_NAME)';
    @endphp

    <section>
        <h2>1. Service</h2>
        <p>
            Droppie is a trip log. Users save trips between addresses, distances are calculated with
            Google Maps services, and PDF reports can be generated from the saved trips.
            Droppie is operated by {{ $operator }}.
        </p>
    </section>

    <section>
        <h2>2. Account</h2>
        <p>
            You must be at least 16 years old to use Droppie. You must give a working email address and keep
            your password secret. You are responsible for the activity in your account.
        </p>
    </section>

    <section>
        <h2>3. Accuracy</h2>
        <p>
            Distances and odometer readings are calculated estimates and may differ from your actual driving.
            Check your reports before you use them for accounting, reimbursement or tax purposes.
        </p>
    </section>

    <section>
        <h2>4. Acceptable use</h2>
        <p>You must not:</p>
        <ul>
            <li>use Droppie for anything unlawful;</li>
            <li>try to access other users' data;</li>
            <li>send automated bulk requests;</li>
            <li>try to overload Droppie or bypass its limits.</li>
        </ul>
    </section>

    <section>
        <h2>5. Google Maps</h2>
        <p>
            Droppie uses Google Maps features and content. By using Droppie you are bound by the
            <a href="https://maps.google.com/help/terms_maps/" rel="noopener" target="_blank">Google Maps/Google Earth Additional Terms of Service</a>
            and the
            <a href="https://policies.google.com/privacy" rel="noopener" target="_blank">Google Privacy Policy</a>.
        </p>
    </section>

    <section>
        <h2>6. Availability and changes</h2>
        <p>
            Droppie is provided as is, without guaranteed uptime, and its features may change.
            We will tell you about material changes to these terms.
        </p>
    </section>

    <section>
        <h2>7. Liability</h2>
        <p>
            Our liability is limited to the extent the law allows. Nothing in these terms limits the rights
            that consumers have under mandatory law.
        </p>
    </section>

    <section>
        <h2>8. Ending use</h2>
        <p>
            You can ask for your account to be deleted by writing to
            @if ($legal['contact_email'])
                <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>.
            @else
                Not configured (LEGAL_CONTACT_EMAIL).
            @endif
            Accounts that break these terms may be suspended.
        </p>
    </section>

    <section>
        <h2>9. Law</h2>
        <p>
            Estonian law applies to these terms. If you are a consumer, you keep the protection of the
            mandatory law of your country of residence.
        </p>
    </section>

    <section>
        <h2>10. Contact</h2>
        @include('legal.partials.operator')
        <p>These terms are effective from {{ $legal['effective_date'] ?? 'Not configured (LEGAL_EFFECTIVE_DATE)' }}.</p>
    </section>
@endsection
