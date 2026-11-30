<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReviewRequest;
use App\Http\Requests\UpdateReviewRequest;
use App\Models\Book;
use App\Models\Review;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function store(StoreReviewRequest $request, Book $book): RedirectResponse
    {
        try {
            Review::create([
                'user_id' => $request->user()->id,
                'book_id' => $book->id,
                'rating' => $request->validated('rating'),
                'comment' => $request->validated('comment'),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            return $this->duplicateReviewResponse($exception);
        }

        return redirect()->route('books.show', $book)->with('success', 'レビューを投稿しました。');
    }

    public function edit(Review $review): View
    {
        $this->authorize('update', $review);
        $review->load('book');

        return view('reviews.edit', compact('review'));
    }

    public function update(UpdateReviewRequest $request, Review $review): RedirectResponse
    {
        $this->authorize('update', $review);
        $review->update([
            'rating' => $request->validated('rating'),
            'comment' => $request->validated('comment'),
        ]);

        return redirect()->route('books.show', $review->book_id)->with('success', 'レビューを更新しました。');
    }

    public function destroy(Review $review): RedirectResponse
    {
        $this->authorize('delete', $review);
        $bookId = $review->book_id;
        $review->delete();

        return redirect()->route('books.show', $bookId)->with('success', 'レビューを削除しました。');
    }

    private function duplicateReviewResponse(UniqueConstraintViolationException $exception): RedirectResponse
    {
        // MySQL のエラーメッセージに含まれるインデックス名で、どの一意制約かを判定する
        if (! str_contains($exception->getMessage(), 'reviews_user_id_book_id_unique')) {
            throw $exception;
        }

        return back()->withInput()->withErrors(['rating' => 'この書籍にはすでにレビューを投稿しています。']);
    }
}
