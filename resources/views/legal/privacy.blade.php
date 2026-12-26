@extends('layouts.legal')

@section('title', 'Privacy Policy - Droppie')
@section('heading', 'Privacy Policy')

@section('document')
    @php
        $contact = $legal['contact_email'];
    @endphp

    <section>
        <h2>1. Controller</h2>
        <p>The controller of your personal data is:</p>
        @include('legal.partials.operator')
    </section>

    <section>
        <h2>2. Data we process</h2>
        <ul>
            <li><strong>Account:</strong> email address, password hash, first and last name, company name, country, home city and its coordinates, travel mode.</li>
            <li><strong>Google sign-in:</strong> Google account identifier, email address, name.</li>
            <li><strong>Vehicle:</strong> registration number, make and model, odometer readings.</li>
            <li><strong>Trips:</strong> dates, start and end addresses (with coordinates), distance, travel mode, generated reports.</li>
            <li><strong>Support messages</strong> that you send to us and our replies.</li>
            <li><strong>Technical:</strong> IP address, browser user agent, time of last activity, request limit counters, application logs, error reports.</li>
        </ul>
    </section>

    <section>
        <h2>3. Purposes and legal bases</h2>
        <ul>
            <li>Providing the service: performance of our contract with you.</li>
            <li>Security, abuse prevention, error diagnosis and aggregate usage figures: our legitimate interests.</li>
        </ul>
    </section>

    <section>
        <h2>4. Recipients</h2>
        <ul>
            <li>
                <strong>Google</strong>: Google Maps Platform receives the address search text, place identifiers and
                addresses used for distance calculation; Google Sign-in is used when you continue with Google.
                We use the Google Maps APIs. See the
                <a href="https://policies.google.com/privacy" rel="noopener" target="_blank">Google Privacy Policy</a>.
            </li>
            <li><strong>Zone.ee</strong>: hosting, database, backups and email.</li>
            <li><strong>Sentry</strong> (EU region): error reports, in which you are identified by your internal user ID only.</li>
            <li><strong>Have I Been Pwned</strong>: only the first characters of a password hash, to reject passwords that have leaked.</li>
        </ul>
        <p>We do not sell your data, and we use no advertising or analytics trackers.</p>
    </section>

    <section>
        <h2>5. Transfers outside the EEA</h2>
        <p>
            Google and other providers may process data outside the European Economic Area under the
            safeguards of Chapter V of the GDPR.
        </p>
    </section>

    <section>
        <h2>6. Retention</h2>
        <ul>
            <li>Account and trip data: until your account is deleted.</li>
            <li>API tokens: expire after 30 days.</li>
            <li>Application logs: 14 days.</li>
            <li>Failed background jobs: 30 days.</li>
            <li>Backups: 14 days, so deleted data disappears from the backups after that.</li>
        </ul>
    </section>

    <section>
        <h2>7. Cookies and local storage</h2>
        <p>
            Droppie sets a session cookie and a CSRF cookie that the site needs to work, and keeps your chosen
            colour theme in your browser's local storage. We use no tracking cookies.
        </p>
    </section>

    <section>
        <h2>8. Your rights</h2>
        <p>
            You have the right to access, correct and erase your data, to restrict or object to its processing,
            and to data portability. To use these rights, write to
            @if ($contact)
                <a href="mailto:{{ $contact }}">{{ $contact }}</a>.
            @else
                Not configured (LEGAL_CONTACT_EMAIL).
            @endif
        </p>
        <p>
            You can complain to the Estonian Data Protection Inspectorate (Andmekaitse Inspektsioon,
            <a href="https://www.aki.ee" rel="noopener" target="_blank">www.aki.ee</a>).
        </p>
    </section>

    <section>
        <h2>9. Changes</h2>
        <p>
            This policy is effective from {{ $legal['effective_date'] ?? 'Not configured (LEGAL_EFFECTIVE_DATE)' }}.
            We will tell you about material changes before they take effect, by email or with a notice in Droppie,
            and update the effective date above.
        </p>
    </section>
@endsection
