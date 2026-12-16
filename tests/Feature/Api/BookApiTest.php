<?php

namespace Tests\Feature\Api;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_paginated_books_with_aggregates_and_newest_first(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $books = collect(range(1, 21))->map(fn (int $number): Book => Book::factory()->for($user)->create([
            'title' => "Book {$number}", 'created_at' => now()->addSeconds($number),
        ]));
        $books[0]->genres()->attach($genre);
        foreach ([5, 5, 4] as $rating) {
            Review::factory()->for($books[0])->create(['rating' => $rating]);
        }

        $response = $this->getJson('/api/v1/books')->assertOk()
            ->assertJsonStructure(['data' => [['id', 'user_id', 'title', 'genres', 'average_rating', 'reviews_count', 'created_at', 'updated_at']], 'links', 'meta']);
        $this->assertSame($books[20]->id, $response->json('data.0.id'));
        $this->assertSame(20, $response->json('meta.per_page'));
        // 平均評価を確かめる書籍は最も古いため、1ページに全件が入る件数で取得する
        $all = $this->getJson('/api/v1/books?per_page=100')->assertOk()->json('data');
        $match = collect($all)->firstWhere('id', $books[0]->id);
        $this->assertSame(4.7, $match['average_rating']);
        $this->assertSame(3, $match['reviews_count']);
        $this->assertSame($genre->id, $match['genres'][0]['id']);

        $plain = Book::factory()->for($user)->create();
        $found = $this->getJson('/api/v1/books?keyword='.urlencode($plain->title))->assertOk()->json('data.0');
        $this->assertNull($found['average_rating']);
        $this->assertSame(0, $found['reviews_count']);
    }

    public function test_index_search_filters_and_validation(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $book = Book::factory()->for($user)->create(['title' => 'ハンドブック Clean Code', 'author' => '別の著者']);
        $book->genres()->attach($genre);
        Book::factory()->for($user)->create(['title' => '別の本', 'author' => 'Clean Code']);
        Book::factory()->for($user)->create(['title' => '別の本2', 'author' => 'バンド作者']);

        $bandResults = $this->getJson('/api/v1/books?keyword=%E3%83%90%E3%83%B3%E3%83%89')->assertJsonCount(1, 'data');
        $this->assertNotSame($book->id, $bandResults->json('data.0.id'));
        $this->getJson('/api/v1/books?keyword=clean')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/books?keyword=%25')->assertJsonCount(0, 'data');
        // _ と \ も、任意の1文字やエスケープではなく文字として扱う
        Book::factory()->for($user)->create(['title' => 'A_B本', 'author' => '著者X']);
        Book::factory()->for($user)->create(['title' => 'AXB本', 'author' => '著者Y']);
        Book::factory()->for($user)->create(['title' => 'C\\D本', 'author' => '著者Z']);
        $this->getJson('/api/v1/books?keyword='.urlencode('A_B'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'A_B本');
        $this->getJson('/api/v1/books?keyword='.urlencode('C\\D'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'C\\D本');
        $this->getJson('/api/v1/books?genre_id='.$genre->id)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/books?per_page=0')->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page' => '1ページの件数は1以上で指定してください。']);
        $this->getJson('/api/v1/books?per_page=101')->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page' => '1ページの件数は100以下で指定してください。']);
        $this->getJson('/api/v1/books?genre_id=999')->assertUnprocessable()
            ->assertJsonValidationErrors(['genre_id' => '指定されたジャンルは存在しません。']);
        $this->assertSame(1, $this->getJson('/api/v1/books?per_page=1')->json('meta.per_page'));
    }

    public function test_show_contains_reviews_without_exposing_email_and_missing_book_is_json_without_accept_header(): void
    {
        $book = Book::factory()->create();
        $reviewer = User::factory()->create(['name' => 'Reviewer Name', 'email' => 'private@example.com']);
        $review = Review::factory()->for($book)->for($reviewer)->create(['rating' => 5, 'comment' => 'Great']);
        $this->getJson("/api/v1/books/{$book->id}")->assertOk()
            ->assertJsonPath('data.reviews.0.user_name', 'Reviewer Name')
            ->assertJsonPath('data.reviews.0.rating', 5)
            ->assertJsonPath('data.reviews.0.comment', 'Great')
            ->assertJsonPath('data.reviews.0.created_at', $review->created_at->toIso8601String())
            ->assertDontSee('private@example.com');

        $this->get('/api/v1/books/999')->assertNotFound()
            ->assertExactJson(['message' => '指定された書籍が見つかりません。']);
    }

    public function test_store_validation_and_success(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $payload = $this->bookPayload($user->id, [$genre->id]);

        $response = $this->postJson('/api/v1/books', $payload)->assertCreated()->assertJsonMissingPath('data.reviews');
        $this->assertDatabaseHas('books', ['id' => $response->json('data.id'), 'user_id' => $user->id]);
        $this->assertDatabaseHas('book_genre', ['book_id' => $response->json('data.id'), 'genre_id' => $genre->id]);
        $this->post('/api/v1/books', [])->assertUnprocessable()->assertJsonValidationErrors(['title', 'user_id'])
            ->assertJsonPath('message', fn (string $message): bool => str_contains($message, '（他に'));
        $this->postJson('/api/v1/books', $this->bookPayload(999, [$genre->id]))->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => '指定された登録者は存在しません。']);
        $this->postJson('/api/v1/books', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['isbn' => 'このISBNはすでに登録されています。']);
    }

    public function test_api_can_create_and_list_a_book_without_isbn_or_published_date(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $payload = $this->bookPayload($user->id, [$genre->id]);
        $payload['isbn'] = '';
        $payload['published_date'] = '';

        $response = $this->postJson('/api/v1/books', $payload)->assertCreated()
            ->assertJsonPath('data.isbn', null)
            ->assertJsonPath('data.published_date', null);
        $this->assertDatabaseHas('books', ['id' => $response->json('data.id'), 'isbn' => null, 'published_date' => null]);
        $this->getJson('/api/v1/books')->assertOk()->assertJsonPath('data.0.isbn', null);
        $this->get(route('books.show', $response->json('data.id')))->assertOk()->assertSee('未登録');
    }

    public function test_update_preserves_omitted_nullable_fields_and_rejects_owner_change(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($user)->create(['description' => 'Keep me', 'image_url' => 'https://example.com/a.png']);
        $genre = Genre::factory()->create();
        $payload = $this->bookPayload($user->id, [$genre->id]);
        $payload['isbn'] = $book->isbn;
        unset($payload['description'], $payload['image_url']);
        $this->putJson("/api/v1/books/{$book->id}", $payload)->assertOk()->assertJsonMissingPath('data.reviews');
        $this->assertSame('Keep me', $book->fresh()->description);
        $payload['description'] = null;
        $this->putJson("/api/v1/books/{$book->id}", $payload)->assertOk();
        $this->assertNull($book->fresh()->description);
        $payload['user_id'] = $other->id;
        $this->putJson("/api/v1/books/{$book->id}", $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => '登録者IDは変更できません。']);
        $this->putJson('/api/v1/books/999', $payload)->assertNotFound();
        $this->patchJson("/api/v1/books/{$book->id}", $payload)->assertStatus(405);
    }

    public function test_destroy_removes_book_and_cascaded_relations(): void
    {
        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $user = User::factory()->create();
        $book->genres()->attach($genre);
        $review = Review::factory()->for($book)->create();
        $book->favoritedByUsers()->attach($user);
        $review->likedByUsers()->attach($user);

        $this->deleteJson("/api/v1/books/{$book->id}")->assertNoContent();
        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('favorites', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $review->id]);
        $this->deleteJson('/api/v1/books/999')->assertNotFound();
    }

    public function test_unknown_api_url_returns_a_generic_not_found_message(): void
    {
        $this->get('/api/v1/unknown')->assertNotFound()->assertExactJson(['message' => 'ページが見つかりません']);
        $this->get('/api/v1/books/abc')->assertNotFound()->assertExactJson(['message' => 'ページが見つかりません']);
        $this->get('/api/v1/books/999')->assertNotFound()->assertExactJson(['message' => '指定された書籍が見つかりません。']);
    }

    public function test_owner_deleted_after_validation_returns_a_user_id_error(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        // 入力チェックの後、書籍を保存する前に登録者が削除された状況を再現する
        Book::creating(function () use ($user): void {
            User::whereKey($user->id)->delete();
        });

        try {
            $this->postJson('/api/v1/books', $this->bookPayload($user->id, [$genre->id]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['user_id' => '指定された登録者は存在しません。'])
                ->assertJsonMissingValidationErrors(['genres']);
            $this->assertDatabaseCount('books', 0);
        } finally {
            Book::flushEventListeners();
        }
    }

    private function bookPayload(int $userId, array $genres): array
    {
        return [
            'user_id' => $userId, 'title' => 'API Book', 'author' => 'API Author',
            'isbn' => '9781234567890', 'published_date' => '2024-01-31',
            'description' => 'Description', 'image_url' => null, 'genres' => $genres,
        ];
    }
}
