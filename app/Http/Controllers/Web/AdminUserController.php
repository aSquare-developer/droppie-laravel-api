<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public const PER_PAGE = 25;

    /** @var array<string, string> sort key => label */
    public const SORTS = [
        'last_active' => 'Last active',
        'registered' => 'Newest',
    ];

    public function __invoke(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));
        $sort = array_key_exists((string) $request->query('sort'), self::SORTS) ? (string) $request->query('sort') : 'last_active';

        $users = User::query()
            ->with('profile:id,user_id,first_name,last_name')
            ->withCount(['routes', 'socialAccounts'])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.addcslashes($search, '\\%_').'%';

                $query->where(fn (Builder $query) => $query
                    ->where('email', 'like', $like)
                    ->orWhereHas('profile', fn (Builder $profile) => $profile
                        ->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)));
            })
            ->when(
                $sort === 'last_active',
                // Users who were never active go last; MariaDB sorts NULL first in ascending order.
                fn (Builder $query) => $query->orderByRaw('last_active_at IS NULL')->orderByDesc('last_active_at'),
                fn (Builder $query) => $query->orderByDesc('created_at'),
            )
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('admin.users', [
            'users' => $users,
            'search' => $search,
            'sort' => $sort,
            'sorts' => self::SORTS,
        ]);
    }
}
