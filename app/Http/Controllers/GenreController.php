<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreGenreRequest;
use App\Http\Requests\UpdateGenreRequest;
use App\Models\Genre;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class GenreController extends Controller
{
    public function index(): View
    {
        $genres = Genre::withCount('books')->orderBy('id')->get();

        return view('genres.index', compact('genres'));
    }

    public function create(): View
    {
        return view('genres.create');
    }

    public function store(StoreGenreRequest $request): RedirectResponse
    {
        try {
            Genre::create($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            return $this->duplicateNameResponse($exception);
        }

        return redirect()->route('genres.index')->with('success', 'ジャンルを登録しました。');
    }

    public function show(Genre $genre): View
    {
        $books = $genre->books()->with('genres')->orderBy('books.id')->paginate(10);

        if ($books->currentPage() > $books->lastPage()) {
            abort(404);
        }

        return view('genres.show', compact('genre', 'books'));
    }

    public function edit(Genre $genre): View
    {
        return view('genres.edit', compact('genre'));
    }

    public function update(UpdateGenreRequest $request, Genre $genre): RedirectResponse
    {
        try {
            $genre->update($request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            return $this->duplicateNameResponse($exception);
        }

        return redirect()->route('genres.show', $genre);
    }

    public function destroy(Genre $genre): RedirectResponse
    {
        if ($genre->books()->exists()) {
            return redirect()->route('genres.index')->with('error', 'このジャンルには書籍が登録されているため、削除できません。');
        }

        try {
            $genre->delete();
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) !== 1451) {
                throw $exception;
            }

            return redirect()->route('genres.index')->with('error', 'このジャンルには書籍が登録されているため、削除できません。');
        }

        return redirect()->route('genres.index')->with('success', 'ジャンルを削除しました。');
    }

    /**
     * 検証後に同じジャンル名が登録された場合は、名前の重複エラーとして入力画面へ戻す。
     */
    private function duplicateNameResponse(UniqueConstraintViolationException $exception): RedirectResponse
    {
        // MySQL のエラーメッセージに含まれるインデックス名で、どの一意制約かを判定する
        if (! str_contains($exception->getMessage(), 'genres_name_unique')) {
            throw $exception;
        }

        return back()->withInput()->withErrors(['name' => (new StoreGenreRequest)->messages()['name.unique']]);
    }
}
