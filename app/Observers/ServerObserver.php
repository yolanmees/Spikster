<?php

namespace App\Observers;

use App\Models\Server;
use Illuminate\Support\Facades\Auth;

class ServerObserver
{
    /**
     * Give a new server to the user who created it.
     */
    public function creating(Server $server): void
    {
        if ($server->user_id === null && Auth::check()) {
            $server->user_id = Auth::id() === null ? null : (int) Auth::id();
        }
    }
}
