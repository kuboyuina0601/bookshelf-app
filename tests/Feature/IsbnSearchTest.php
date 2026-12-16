<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IsbnSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_search_maps_volume_information_and_keeps_a_full_date(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response([
            'totalItems' => 1,
            'items' => [['volumeInfo' => [
                'title' => '本の題名',
                'authors' => ['著者一', '著者二'],
                'description' => '説明',
                'imageLinks' => ['thumbnail' => 'http://example.com/cover.jpg'],
                'publishedDate' => '2024-02-29',
            ]]],
        ])]);

        $this->actingAs(User::factory()->create())
            ->getJson('/books/isbn/9784000000004')
            ->assertOk()
            ->assertExactJson([
                'title' => '本の題名', 'author' => '著者一, 著者二', 'description' => '説明',
                'image_url' => 'https://example.com/cover.jpg', 'published_date' => '2024-02-29',
            ]);
    }

    public function test_year_only_and_year_month_dates_are_omitted(): void
    {
        foreach (['2024', '2024-02'] as $date) {
            Http::fake(['www.googleapis.com/*' => Http::response([
                'totalItems' => 1,
                'items' => [['volumeInfo' => ['title' => '題名', 'publishedDate' => $date]]],
            ])]);

            $this->actingAs(User::factory()->create())
                ->getJson('/books/isbn/9784000000004')
                ->assertOk()->assertJsonPath('published_date', null);
        }
    }

    public function test_missing_fields_are_returned_as_null(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response([
            'totalItems' => 1, 'items' => [['volumeInfo' => []]],
        ])]);

        $this->actingAs(User::factory()->create())
            ->getJson('/books/isbn/9784000000004')
            ->assertOk()
            ->assertExactJson([
                'title' => null, 'author' => null, 'description' => null,
                'image_url' => null, 'published_date' => null,
            ]);
    }

    public function test_not_found_is_returned_as_a_404(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response(['totalItems' => 0])]);

        $this->actingAs(User::factory()->create())
            ->getJson('/books/isbn/9784000000004')
            ->assertNotFound()->assertExactJson(['error' => '該当する書籍が見つかりませんでした。']);
    }

    public function test_api_server_error_is_returned_as_a_502(): void
    {
        Http::fake(['www.googleapis.com/*' => Http::response([], 500)]);

        $this->actingAs(User::factory()->create())
            ->getJson('/books/isbn/9784000000004')
            ->assertStatus(502)
            ->assertExactJson(['error' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。']);
    }

    public function test_connection_error_is_returned_as_a_502(): void
    {
        Http::fake(['www.googleapis.com/*' => function (): never {
            throw new ConnectionException('接続できません。');
        }]);

        $this->actingAs(User::factory()->create())
            ->getJson('/books/isbn/9784000000004')
            ->assertStatus(502)
            ->assertExactJson(['error' => '書籍情報を取得できませんでした。時間をおいて再度お試しください。']);
    }

    public function test_invalid_isbn_is_rejected_without_sending_a_request(): void
    {
        $user = User::factory()->create();

        foreach (['123456789012', '12345678901ab'] as $isbn) {
            $this->actingAs($user)->getJson('/books/isbn/'.$isbn)
                ->assertUnprocessable()
                ->assertExactJson(['error' => 'ISBNは13桁の数字で入力してください。']);
        }

        Http::assertNothingSent();
    }

    public function test_guest_receives_json_unauthorized_response(): void
    {
        $this->getJson('/books/isbn/9784000000004')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_api_key_is_added_to_the_query_when_configured(): void
    {
        config(['services.google_books.key' => 'test-key']);
        Http::fake(['www.googleapis.com/*' => Http::response(['totalItems' => 0])]);

        $this->actingAs(User::factory()->create())->getJson('/books/isbn/9784000000004')->assertNotFound();

        Http::assertSent(function (Request $request): bool {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return parse_url($request->url(), PHP_URL_PATH) === '/books/v1/volumes'
                && ($query['q'] ?? null) === 'isbn:9784000000004'
                && ($query['key'] ?? null) === 'test-key';
        });
    }

    public function test_isbn_route_is_registered_before_the_book_show_route(): void
    {
        $this->assertSame('books.isbn', app('router')->getRoutes()->match(
            \Illuminate\Http\Request::create('/books/isbn/9784000000004', 'GET')
        )->getName());
    }
}
