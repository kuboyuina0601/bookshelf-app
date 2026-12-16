<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use App\Models\Genre;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BookController extends Controller
{
    public function index(Request $request): View
    {
        ['keyword' => $keyword, 'genreId' => $genreId, 'sort' => $sort] = $this->normaliseListParameters($request);

        $books = Book::with('genres')
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->searchKeyword($keyword)
            ->inGenre($genreId)
            ->sortBy($sort)
            ->paginate(10)
            ->withQueryString();

        if ($books->currentPage() > $books->lastPage()) {
            abort(404);
        }

        return view('books.index', ['books' => $books, 'genres' => Genre::orderBy('id')->get()]);
    }

    /**
     * 検索条件を型と許可値に合わせて整える。
     *
     * 無視した条件はリクエストからも取り除く。検索フォームのBladeが request() の値をそのまま表示し、
     * ページ送りのリンクも現在のクエリ文字列を引き継ぐため、配列などの不正な値を残さないようにする。
     *
     * @return array{keyword: ?string, genreId: ?int, sort: string}
     */
    private function normaliseListParameters(Request $request): array
    {
        $keyword = $request->query('keyword');
        $keyword = is_string($keyword) && mb_strlen($keyword) <= 255 ? trim($keyword) : null;
        $keyword = $keyword === '' ? null : $keyword;

        $genre = $request->query('genre');
        $normalisedGenre = is_string($genre) && ctype_digit($genre) ? ltrim($genre, '0') : '';
        $genreId = $normalisedGenre !== '' && filter_var($normalisedGenre, FILTER_VALIDATE_INT) !== false
            ? (int) $normalisedGenre : null;

        $sort = $request->query('sort');
        $sort = is_string($sort) && in_array($sort, Book::SORT_OPTIONS, true) ? $sort : 'newest';

        collect(['keyword' => $keyword, 'genre' => $genreId, 'sort' => $sort === $request->query('sort') ? $sort : null])
            ->filter(fn (mixed $value): bool => $value === null)
            ->keys()
            ->each(fn (string $key) => $request->query->remove($key));

        return ['keyword' => $keyword, 'genreId' => $genreId, 'sort' => $sort];
    }

    public function create(): View
    {
        return view('books.create', ['genres' => Genre::orderBy('id')->get()]);
    }

    public function store(StoreBookRequest $request): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request): void {
                $book = $request->user()->books()->create(Arr::except($request->validated(), ['genres']));
                $book->genres()->sync($request->validated('genres'));
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->duplicateIsbnResponse($exception);
        } catch (QueryException $exception) {
            return $this->deletedGenreResponse($exception);
        }

        return redirect()->route('books.index')->with('success', '書籍を登録しました。');
    }

    public function show(Book $book): View
    {
        $book->load([
            'genres',
            'reviews' => fn ($query) => $query->orderBy('created_at')->orderBy('id'),
            'reviews.user',
            'reviews.likedByUsers',
        ]);

        return view('books.show', compact('book'));
    }

    public function edit(Book $book): View
    {
        $this->authorize('update', $book);
        $book->load('genres');

        return view('books.edit', ['book' => $book, 'genres' => Genre::orderBy('id')->get()]);
    }

    public function update(UpdateBookRequest $request, Book $book): RedirectResponse
    {
        $this->authorize('update', $book);

        try {
            DB::transaction(function () use ($request, $book): void {
                $book->update(Arr::except($request->validated(), ['genres']));
                $book->genres()->sync($request->validated('genres'));
            });
        } catch (UniqueConstraintViolationException $exception) {
            return $this->duplicateIsbnResponse($exception);
        } catch (QueryException $exception) {
            return $this->deletedGenreResponse($exception);
        }

        return redirect()->route('books.show', $book)->with('success', '書籍を更新しました。');
    }

    public function destroy(Book $book): RedirectResponse
    {
        $this->authorize('delete', $book);
        $book->delete();

        return redirect()->route('books.index')->with('success', '書籍を削除しました。');
    }

    /**
     * 検証後に同じISBNが登録された場合は、ISBNの重複エラーとして入力画面へ戻す。
     */
    private function duplicateIsbnResponse(UniqueConstraintViolationException $exception): RedirectResponse
    {
        if (! str_contains($exception->getMessage(), 'books_isbn_unique')) {
            throw $exception;
        }

        return back()->withInput()->withErrors(['isbn' => 'このISBNはすでに登録されています。']);
    }

    /**
     * 検証後に選択したジャンルが削除された場合（外部キー制約違反 1452）は、ジャンルのエラーとして入力画面へ戻す。
     */
    private function deletedGenreResponse(QueryException $exception): RedirectResponse
    {
        if (($exception->errorInfo[1] ?? null) !== 1452) {
            throw $exception;
        }

        return back()->withInput()->withErrors(['genres' => (new StoreBookRequest)->messages()['genres.*.exists']]);
    }
}
