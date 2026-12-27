<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

abstract class Controller
{
    protected function actor(Request $request): User
    {
        return $request->user() ?? abort(401);
    }

    /** Names a message in the interface dictionary, so its wording and language live there. */
    protected function notice(string $key): void
    {
        Inertia::flash('notice', $key);
    }
}
