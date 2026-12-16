<?php

namespace Tests\Unit;

use App\Services\GoogleBooksService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleBooksServiceTest extends TestCase
{
    public function test_it_maps_google_books_volume_information(): void
    {
        Http::preventStrayRequests();
        Http::fake(['www.googleapis.com/*' => Http::response([
            'totalItems' => 1,
            'items' => [['volumeInfo' => [
                'title' => '題名',
                'authors' => ['著者一', '著者二'],
                'description' => '説明',
                'imageLinks' => ['smallThumbnail' => 'http://example.com/small.jpg'],
                'publishedDate' => '2024-02-30',
            ]]],
        ])]);

        $this->assertSame([
            'title' => '題名', 'author' => '著者一, 著者二', 'description' => '説明',
            'image_url' => 'https://example.com/small.jpg', 'published_date' => null,
        ], app(GoogleBooksService::class)->searchByIsbn('9784000000004'));
    }
}
