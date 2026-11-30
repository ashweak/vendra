<?php

namespace App\Http\Controllers;

use App\Models\Control\Probe;
use Illuminate\Http\Request;

/** Scanner bait: looks like any missing page, but records who knocked (for Vendra Control's security center). */
class DecoyController extends Controller
{
    public function __invoke(Request $request)
    {
        $ip = (string) $request->ip();
        // At most 200 rows per address per day, so a flood can't fill the database.
        if (Probe::where('ip', $ip)->where('created_at', '>', now()->subDay())->count() < 200) {
            Probe::create([
                'ip' => $ip,
                'path' => mb_substr('/'.$request->path(), 0, 255),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 255),
                'created_at' => now(),
            ]);
        }

        abort(404);
    }
}
