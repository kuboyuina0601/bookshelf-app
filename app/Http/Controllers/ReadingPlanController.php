<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ReadingPlanController extends Controller
{
    /** 仮実装。応用機能の実装ステップで置き換える。 */
    public function index(Request $request): View
    {
        return view('reading-plans.index', [
            'readingPlans' => new LengthAwarePaginator([], 0, 10),
            'currentStatus' => $request->query('status'),
        ]);
    }
}
