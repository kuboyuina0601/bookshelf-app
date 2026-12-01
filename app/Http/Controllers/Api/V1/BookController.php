<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexBookRequest;
use App\Http\Requests\Api\V1\StoreBookRequest;
use App\Http\Requests\Api\V1\UpdateBookRequest;
use App\Http\Resources\BookResource;
use App\Models\Book;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class BookController extends Controller
{
    public function index(IndexBookRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();
        $query = Book::with('genres')->withAvg('reviews', 'rating')->withCount('reviews');

        if (isset($validated['keyword']) && $validated['keyword'] !== '') {
            $like = '%'.addcslashes($validated['keyword'], '\\%_').'%';
            $query->where(function (Builder $query) use ($like): void {
                $query->where('title', 'like', $like)->orWhere('author', 'like', $like);
            });
        }

        if (! empty($validated['genre_id'])) {
            $genreId = $validated['genre_id'];
            $query->whereHas('genres', fn (Builder $query): Builder => $query->whereKey($genreId));
        }

        $books = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();

        return BookResource::collection($books);
    }

    public function store(StoreBookRequest $request): JsonResponse
    {
        try {
            $book = DB::transaction(function () use ($request): Book {
                $data = $request->validated();
                $book = Book::create(Arr::except($data, ['genres']));
                $book->genres()->sync($data['genres']);

                return $book;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwDuplicateIsbn($exception);
        } catch (QueryException $exception) {
            $this->throwMissingReference($exception);
        }

        return (new BookResource($book->load('genres')->loadAvg('reviews', 'rating')->loadCount('reviews')))
            ->response()->setStatusCode(HttpResponse::HTTP_CREATED);
    }

    public function show(Book $book): BookResource
    {
        $book->load([
            'genres',
            'reviews' => fn (HasMany $query): HasMany => $query->orderBy('created_at')->orderBy('id'),
            'reviews.user',
        ])->loadAvg('reviews', 'rating')->loadCount('reviews');

        return new BookResource($book);
    }

    public function update(UpdateBookRequest $request, Book $book): BookResource
    {
        try {
            DB::transaction(function () use ($request, $book): void {
                $data = $request->validated();
                $book->update(Arr::except($data, ['genres', 'user_id']));
                $book->genres()->sync($data['genres']);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwDuplicateIsbn($exception);
        } catch (QueryException $exception) {
            $this->throwMissingReference($exception);
        }

        return new BookResource($book->load('genres')->loadAvg('reviews', 'rating')->loadCount('reviews'));
    }

    public function destroy(Book $book): Response
    {
        $book->delete();

        return response()->noContent();
    }

    private function throwDuplicateIsbn(UniqueConstraintViolationException $exception): never
    {
        // MySQL のエラーメッセージに含まれるインデックス名で、どの一意制約かを判定する
        if (! str_contains($exception->getMessage(), 'books_isbn_unique')) {
            throw $exception;
        }

        throw ValidationException::withMessages(['isbn' => ['このISBNはすでに登録されています。']]);
    }

    private function throwMissingReference(QueryException $exception): never
    {
        // 入力チェックの後に、指定した登録者やジャンルが削除された場合（外部キー制約違反 1452）。
        // どの外部キーかは、MySQL のエラーメッセージに含まれる制約名で判定する
        if (($exception->errorInfo[1] ?? null) === 1452) {
            if (str_contains($exception->getMessage(), 'books_user_id_foreign')) {
                throw ValidationException::withMessages(['user_id' => ['指定された登録者は存在しません。']]);
            }

            if (str_contains($exception->getMessage(), 'book_genre_genre_id_foreign')) {
                throw ValidationException::withMessages(['genres' => ['選択されたジャンルは存在しません。']]);
            }
        }

        throw $exception;
    }
}
