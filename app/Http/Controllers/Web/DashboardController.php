<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Insights\MonthOverview;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Genel bakış: bu ayın hikâyesi, günlük harita, bütçeler, son kayıtlar, 12 ay. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, MonthOverview $overview): View
    {
        $user = $request->user();

        return view('dashboard', [
            'o' => $overview->for((int) $user->id, (string) $user->currency),
            'firstName' => strtok((string) $user->name, ' ') ?: '',
        ]);
    }
}
