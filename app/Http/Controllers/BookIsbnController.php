<?php

namespace App\Http\Controllers;

use App\Exceptions\GoogleBooksException;
use App\Services\GoogleBooksService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class BookIsbnController extends Controller
{
    /**
     * ISBNを検証し、Google Booksの書籍情報をJSONで返す。
     */
    public function __invoke(string $isbn, GoogleBooksService $googleBooks): JsonResponse
    {
        $validator = Validator::make(['isbn' => $isbn], [
            'isbn' => ['required', 'regex:/^\d{13}$/'],
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'ISBNは13桁の数字で入力してください。'], 422);
        }

        try {
            $book = $googleBooks->searchByIsbn($isbn);
        } catch (GoogleBooksException) {
            return response()->json([
                'error' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。',
            ], 502);
        }

        if ($book === null) {
            return response()->json(['error' => '該当する書籍が見つかりませんでした。'], 404);
        }

        return response()->json($book);
    }
}
