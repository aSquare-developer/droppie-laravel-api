@php
    $status = ($route->distance_status ?? \App\Enums\DistanceStatus::Pending)->value;
    $locked = $route->isDistanceCalculationInProgress();
@endphp

<article
    class="route-card status-{{ $status }}"
    data-route-card
    data-route-id="{{ $route->id }}"
    data-route-active="{{ $locked ? 'true' : 'false' }}"
>
    <div class="route-path">
        <span class="path-dot"></span>
        <div>
            <strong>{{ $route->startAddress?->formatted_address }}</strong>
            <span>{{ $route->endAddress?->formatted_address }}</span>
        </div>
    </div>

    <div class="route-side">
        <div class="route-meta">
            {{-- Only unusual states get a badge; completed routes just show their distance. --}}
            <span class="status-pill" data-route-status-label>{{ $statusLabels[$status] ?? $status }}</span>
            @if ($route->travel_mode && ! $route->travel_mode->usesCar())
                <span class="mode-pill">{{ $route->travel_mode->label() }}</span>
            @endif
            <strong data-route-distance-label>{{ $distanceLabel($route->distance_km) }}</strong>
        </div>

        <div class="route-actions">
            @if ($locked)
                <button type="button" class="text-action" disabled title="Available after distance calculation finishes">Edit</button>
                <button type="button" class="text-action danger-text" disabled title="Available after distance calculation finishes">Delete</button>
            @else
                <a class="text-action" href="{{ route('dashboard', [...request()->query(), 'edit' => $route->id]) }}">Edit</a>
                <form method="POST" action="{{ route('web.routes.destroy', $route) }}" data-confirm="Delete this route?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="text-action danger-text">Delete</button>
                </form>
            @endif
        </div>
    </div>

    <p class="route-note" data-route-error @if (blank($route->distance_error)) hidden @endif>{{ $route->distance_error }}</p>
</article>
