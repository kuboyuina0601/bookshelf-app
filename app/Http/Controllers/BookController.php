<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class BookController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10);

        if ($books->currentPage() > $books->lastPage()) {
            abort(404);
        }

        return view('books.index', compact('books'));
    }

    public function create()
    {
        return view('books.create', ['genres' => Genre::orderBy('id')->get()]);
    }

    public function store(StoreBookRequest $request)
    {
        try {
            DB::transaction(function () use ($request) {
                $book = $request->user()->books()->create(Arr::except($request->validated(), ['genres']));
                $book->genres()->sync($request->validated('genres'));
            });
        } catch (UniqueConstraintViolationException $exception) {
            return back()->withInput()->withErrors(['isbn' => 'このISBNはすでに登録されています。']);
        }

        return redirect()->route('books.index')->with('success', '書籍を登録しました。');
    }

    public function show(Book $book)
    {
        $book->load([
            'genres',
            'reviews' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'reviews.user',
            'reviews.likedByUsers',
        ]);

        return view('books.show', compact('book'));
    }

    public function edit(Book $book)
    {
        $this->authorize('update', $book);
        $book->load('genres');

        return view('books.edit', ['book' => $book, 'genres' => Genre::orderBy('id')->get()]);
    }

    public function update(UpdateBookRequest $request, Book $book)
    {
        $this->authorize('update', $book);

        try {
            DB::transaction(function () use ($request, $book) {
                $book->update(Arr::except($request->validated(), ['genres']));
                $book->genres()->sync($request->validated('genres'));
            });
        } catch (UniqueConstraintViolationException $exception) {
            return back()->withInput()->withErrors(['isbn' => 'このISBNはすでに登録されています。']);
        }

        return redirect()->route('books.show', $book)->with('success', '書籍を更新しました。');
    }

    public function destroy(Book $book)
    {
        $this->authorize('delete', $book);
        $book->delete();

        return redirect()->route('books.index')->with('success', '書籍を削除しました。');
    }
}
