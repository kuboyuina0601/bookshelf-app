<?php

namespace App\Http\Controllers;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class NotificationController extends Controller
{
    /** 仮実装。応用機能の実装ステップで置き換える。 */
    public function index(): View
    {
        return view('notifications.index', [
            'notifications' => new LengthAwarePaginator([], 0, 10),
        ]);
    }
}
