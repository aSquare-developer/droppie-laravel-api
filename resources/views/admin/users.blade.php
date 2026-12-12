@extends('layouts.workspace')

@section('title', 'Users - Admin - Droppie')

@section('content')
    @php
        $tz = 'Europe/Tallinn';
    @endphp
    <section class="panel-section">
        <div class="section-title">
            <div>
                <h2>Users</h2>
                <p>{{ number_format($users->total(), 0, '.', ' ') }} {{ $search !== '' ? 'found' : 'registered' }}. Last activity is updated at most every 5 minutes. Times are Tallinn time.</p>
            </div>
            <a class="ghost-action" href="{{ route('admin') }}">Back to overview</a>
        </div>

        <form method="GET" action="{{ route('admin.users') }}" class="filters-bar" role="search">
            <label class="search-field">
                <span class="sr-only">Search by name or email</span>
                <input name="search" type="search" value="{{ $search }}" placeholder="Search by name or email">
            </label>
            <label>
                <span class="sr-only">Sort</span>
                <select name="sort">
                    @foreach ($sorts as $value => $label)
                        <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div class="filter-actions">
                <button type="submit" class="secondary-action">Search</button>
                @if ($search !== '')
                    <a class="ghost-action" href="{{ route('admin.users', ['sort' => $sort]) }}">Reset</a>
                @endif
            </div>
        </form>

        @if ($users->isEmpty())
            <p class="admin-note">No users found.</p>
        @else
            <div class="table-wrap">
                <table class="report-table admin-users-table">
                    <thead>
                        <tr>
                            <th scope="col">Name</th>
                            <th scope="col">Email</th>
                            <th scope="col">Role</th>
                            <th scope="col">Sign-in</th>
                            <th scope="col">Registered</th>
                            <th scope="col">Last active</th>
                            <th scope="col" class="numeric">Routes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $listedUser)
                            @php
                                $name = trim(($listedUser->profile?->first_name ?? '').' '.($listedUser->profile?->last_name ?? ''));
                            @endphp
                            <tr>
                                <td data-label="Name">{{ $name !== '' ? $name : '—' }}</td>
                                <td data-label="Email">
                                    <span>
                                        {{ $listedUser->email }}
                                        @unless ($listedUser->email_verified_at)
                                            <span class="mode-pill">not verified</span>
                                        @endunless
                                    </span>
                                </td>
                                <td data-label="Role">{{ $listedUser->role->value }}</td>
                                <td data-label="Sign-in">{{ $listedUser->social_accounts_count > 0 ? 'Google' : 'Password' }}</td>
                                <td data-label="Registered">
                                    <time datetime="{{ $listedUser->created_at?->toIso8601String() }}">{{ $listedUser->created_at?->timezone($tz)->format('d.m.Y') }}</time>
                                </td>
                                <td data-label="Last active">
                                    @if ($listedUser->last_active_at)
                                        <time datetime="{{ $listedUser->last_active_at->toIso8601String() }}" title="{{ $listedUser->last_active_at->timezone($tz)->format('d.m.Y H:i') }}">{{ $listedUser->last_active_at->diffForHumans() }}</time>
                                    @else
                                        Never
                                    @endif
                                </td>
                                <td data-label="Routes" class="numeric">{{ number_format($listedUser->routes_count, 0, '.', ' ') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <nav class="pagination" aria-label="Pagination">
                    @if ($users->onFirstPage())
                        <button type="button" class="ghost-action" disabled>Previous</button>
                    @else
                        <a class="ghost-action" href="{{ $users->previousPageUrl() }}">Previous</a>
                    @endif

                    <span>{{ $users->currentPage() }} / {{ $users->lastPage() }}</span>

                    @if ($users->hasMorePages())
                        <a class="ghost-action" href="{{ $users->nextPageUrl() }}">Next</a>
                    @else
                        <button type="button" class="ghost-action" disabled>Next</button>
                    @endif
                </nav>
            @endif
        @endif
    </section>
@endsection
