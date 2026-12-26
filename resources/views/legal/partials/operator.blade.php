{{-- The operator's details; optional lines are left out when they are not configured. --}}
<address class="legal-operator">
    <strong>{{ $legal['operator_name'] ?? 'Not configured (LEGAL_OPERATOR_NAME)' }}</strong>
    @if ($legal['registry_code'])
        <span>Registry code: {{ $legal['registry_code'] }}</span>
    @endif
    @if ($legal['address'])
        <span>Address: {{ $legal['address'] }}</span>
    @endif
    <span>Email:
        @if ($legal['contact_email'])
            <a href="mailto:{{ $legal['contact_email'] }}">{{ $legal['contact_email'] }}</a>
        @else
            Not configured (LEGAL_CONTACT_EMAIL)
        @endif
    </span>
</address>
