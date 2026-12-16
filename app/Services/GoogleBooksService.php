<?php

namespace App\Services;

use App\Exceptions\GoogleBooksException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use JsonException;

class GoogleBooksService
{
    /**
     * ISBNでGoogle Booksを検索し、書籍情報を返す。
     *
     * @return array{title: string|null, author: string|null, description: string|null, image_url: string|null, published_date: string|null}|null
     *
     * @throws GoogleBooksException
     */
    public function searchByIsbn(string $isbn): ?array
    {
        $query = ['q' => 'isbn:'.$isbn];
        $key = config('services.google_books.key');

        if (is_string($key) && $key !== '') {
            $query['key'] = $key;
        }

        try {
            $response = Http::timeout(5)->get('https://www.googleapis.com/books/v1/volumes', $query);
        } catch (ConnectionException $exception) {
            throw new GoogleBooksException('Google Booksへの接続に失敗しました。', previous: $exception);
        }

        if (! $response->successful()) {
            throw new GoogleBooksException('Google Booksから正常な応答を取得できませんでした。');
        }

        try {
            $payload = json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new GoogleBooksException('Google Booksの応答を読み取れませんでした。', previous: $exception);
        }

        if (! is_array($payload)) {
            throw new GoogleBooksException('Google Booksの応答を読み取れませんでした。');
        }

        $items = Collection::make($payload['items'] ?? []);

        if (($payload['totalItems'] ?? null) === 0 || $items->isEmpty()) {
            return null;
        }

        $firstItem = $items->first();
        $volumeInfo = is_array($firstItem) ? ($firstItem['volumeInfo'] ?? null) : null;

        if (! is_array($volumeInfo)) {
            throw new GoogleBooksException('Google Booksの応答を読み取れませんでした。');
        }

        $authors = Collection::make($volumeInfo['authors'] ?? [])
            ->filter(fn (mixed $author): bool => is_string($author) && $author !== '');
        $imageLinks = Collection::make($volumeInfo['imageLinks'] ?? []);
        $imageUrl = $imageLinks->get('thumbnail') ?: $imageLinks->get('smallThumbnail');

        return [
            'title' => is_string($volumeInfo['title'] ?? null) ? $volumeInfo['title'] : null,
            'author' => $authors->isNotEmpty() ? $authors->implode(', ') : null,
            'description' => is_string($volumeInfo['description'] ?? null) ? $volumeInfo['description'] : null,
            'image_url' => is_string($imageUrl) ? str_replace('http://', 'https://', $imageUrl) : null,
            'published_date' => $this->fullPublishedDate($volumeInfo['publishedDate'] ?? null),
        ];
    }

    /**
     * 実在する YYYY-MM-DD 形式の日付だけを返す。
     */
    private function fullPublishedDate(mixed $date): ?string
    {
        if (! is_string($date) || preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            return null;
        }

        return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1]) ? $date : null;
    }
}
