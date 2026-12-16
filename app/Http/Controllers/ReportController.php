<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class ReportController extends Controller
{
    /** 仮実装。応用機能の実装ステップで置き換える。 */
    public function index(): View
    {
        return view('reports.index', [
            'stats' => [
                'summary' => ['total_reviews' => 0, 'books_read' => 0, 'average_rating' => 0],
                'rating_distribution' => collect([0, 0, 0, 0, 0]),
                'top_rated_books' => [],
                'genre_ratings' => [],
            ],
        ]);
    }
}
