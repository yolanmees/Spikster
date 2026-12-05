<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Wordpress;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class WordPressOverviewController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $search = trim((string) $request->query('search', ''));
        $search = substr($search, 0, 100);

        $query = Wordpress::query()->with(['site.server', 'database']);

        if (! $user->can('site.configure')) {
            $query->whereHas('site.server', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            });
        }

        if ($search !== '') {
            $term = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function (Builder $query) use ($term): void {
                $query->where('path', 'like', $term)
                    ->orWhereHas('site', function (Builder $query) use ($term): void {
                        $query->where('domain', 'like', $term);
                    });
            });
        }

        $installations = $query->orderBy('wordpresses.id')->paginate(15)->withQueryString();

        return view('wordpress.overview', compact('installations', 'search'));
    }
}
