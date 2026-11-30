<?php

namespace App\Http\Controllers;

use App\Models\Book;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FavoriteController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $books = $request->user()->favoriteBooks()
            ->orderBy('favorites.created_at')
            ->orderBy('books.id')
            ->paginate(10);

        if ($books->currentPage() > 1 && $books->isEmpty()) {
            return redirect()->route('favorites.index', ['page' => $books->lastPage()]);
        }

        return view('favorites.index', compact('books'));
    }

    public function toggle(Request $request, Book $book): RedirectResponse
    {
        try {
            $request->user()->favoriteBooks()->toggle($book->id);
        } catch (UniqueConstraintViolationException $exception) {
            // MySQL のエラーメッセージに含まれるインデックス名で、どの一意制約かを判定する
            if (! str_contains($exception->getMessage(), 'favorites_user_id_book_id_unique')) {
                throw $exception;
            }
        }

        return back();
    }
}
