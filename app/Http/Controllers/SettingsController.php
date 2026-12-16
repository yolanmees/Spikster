<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Contracts\View\View;

class SettingsController extends Controller
{
    //

    public function users(): View
    {
        $users = User::all();

        return view('settings.users', compact('users'));
    }
}
