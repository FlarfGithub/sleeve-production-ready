<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class JackpotDemoController extends Controller
{
    /**
     * Show Jackpot Engine demo interface
     */
    public function index()
    {
        // Get demo release for initial state
        $release = DB::table('releases')
            ->join('artists', 'releases.artist_id', '=', 'artists.id')
            ->select('releases.*', 'artists.name as artist_name')
            ->whereNull('artists.user_id')->where('artists.slug', 'mira-vale')
            ->orderBy('releases.id')->firstOrFail();

        return view('jackpot-demo.index', [
            'release' => $release,
            'apiUrl' => config('app.url'),
        ]);
    }
}
