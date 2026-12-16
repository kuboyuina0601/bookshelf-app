<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_routes_show_newest_books_with_pagination(): void
    {
        $this->get('/')->assertOk();
        $this->get('/books')->assertOk();

        $user = User::factory()->create();
        $books = collect(range(1, 11))->map(fn ($number) => Book::factory()->for($user)->create([
            'title' => "Book {$number}",
            'created_at' => now()->addSeconds($number),
        ]));

        $pageOne = $this->get('/books')->assertOk()->assertSee('Book 11');
        $this->assertCount(10, $pageOne->viewData('books'));
        $this->assertSame(
            collect(range(11, 2))->map(fn ($number) => "Book {$number}")->all(),
            $pageOne->viewData('books')->pluck('title')->all()
        );
        $pageTwo = $this->get('/books?page=2')->assertOk()->assertSee('Book 1');
        $this->assertCount(1, $pageTwo->viewData('books'));
        $this->get('/books?page=3')->assertNotFound();

        $this->assertCount(11, $books);
    }

    public function test_books_registered_at_the_same_time_are_ordered_by_id_ascending(): void
    {
        $createdAt = now()->subDay();
        $first = Book::factory()->create(['created_at' => $createdAt]);
        $second = Book::factory()->create(['created_at' => $createdAt]);

        $this->get('/books')->assertOk()->assertSeeInOrder([$first->title, $second->title]);
    }

    public function test_newer_books_are_listed_first(): void
    {
        $new = Book::factory()->create(['created_at' => now()->subDay()]);
        $old = Book::factory()->create(['created_at' => now()->subDays(2)]);

        $this->get('/books')->assertOk()->assertSeeInOrder([$new->title, $old->title]);
    }

    public function test_empty_index_and_book_show_work_for_guests(): void
    {
        $this->get('/books')->assertOk();

        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $book->genres()->attach($genre);
        Review::factory()->for($book)->create();

        $this->get("/books/{$book->id}")->assertOk()->assertSee($genre->name);
        $this->get('/books/1abc')->assertNotFound();
        $this->get('/books/999999')->assertNotFound();
        $this->get('/books/create')->assertRedirect('/login');
    }

    public function test_store_creates_a_book_for_the_authenticated_user_and_syncs_genres(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $genres = Genre::factory()->count(2)->create();
        $data = $this->validBookData($genres->modelKeys()) + ['user_id' => $otherUser->id];

        $this->actingAs($user)->post('/books', $data)
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('success', '書籍を登録しました。');

        $book = Book::firstOrFail();
        $this->assertSame($user->id, $book->user_id);
        $this->assertEqualsCanonicalizing($genres->modelKeys(), $book->genres->modelKeys());
    }

    public function test_store_validates_book_fields_with_japanese_messages(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();
        $base = $this->validBookData([$genre->id]);

        $cases = [
            [['title' => ''], 'title', 'タイトルは必須です。'],
            [['author' => ''], 'author', '著者は必須です。'],
            [['isbn' => '123456789012'], 'isbn', 'ISBNは13桁の数字で入力してください。'],
            [['isbn' => '12345678901ab'], 'isbn', 'ISBNは13桁の数字で入力してください。'],
            [['published_date' => '2024-02-30'], 'published_date', '出版日は「2024-01-31」の形式で、実在する日付を入力してください。'],
            [['published_date' => '0999-12-31'], 'published_date', '出版日は1000年1月1日以降の日付を入力してください。'],
            [['image_url' => 'ftp://example.com/cover.jpg'], 'image_url', '画像URLは「http://」か「https://」で始まる正しい形式で入力してください。'],
            [['description' => str_repeat('a', 2001)], 'description', '説明は2000文字以内で入力してください。'],
            [['genres' => []], 'genres', 'ジャンルを1つ以上選択してください。'],
            [['genres' => [999999]], 'genres.0', '選択されたジャンルは存在しません。'],
        ];

        foreach ($cases as [$overrides, $key, $message]) {
            $this->actingAs($user)->post('/books', array_replace($base, $overrides))
                ->assertSessionHasErrors([$key => $message]);
        }

        Book::factory()->create(['isbn' => $base['isbn']]);
        $this->actingAs($user)->post('/books', $base)
            ->assertSessionHasErrors(['isbn' => 'このISBNはすでに登録されています。']);

        $futureDate = array_replace($base, ['isbn' => '9784000000059', 'published_date' => '2999-01-01']);
        $this->actingAs($user)->post('/books', $futureDate)->assertSessionHasNoErrors()->assertRedirect(route('books.index'));
    }

    public function test_owner_can_update_a_book_and_keep_its_isbn(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $genres = Genre::factory()->count(2)->create();

        $this->actingAs($user)->put("/books/{$book->id}", $this->validBookData($genres->modelKeys(), [
            'isbn' => $book->isbn,
            'title' => 'Updated title',
        ]))->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', '書籍を更新しました。');

        $this->assertSame('Updated title', $book->fresh()->title);
        $this->assertEqualsCanonicalizing($genres->modelKeys(), $book->fresh()->genres->modelKeys());
    }

    public function test_book_can_be_created_without_isbn_or_published_date_and_shown_as_unregistered(): void
    {
        $user = User::factory()->create();
        $genre = Genre::factory()->create();

        $this->actingAs($user)->post('/books', $this->validBookData([$genre->id], [
            'isbn' => '', 'published_date' => '',
        ]))->assertRedirect(route('books.index'))->assertSessionHasNoErrors();

        $book = Book::where('user_id', $user->id)->firstOrFail();
        $this->assertNull($book->isbn);
        $this->assertNull($book->published_date);
        $this->get(route('books.show', $book))->assertOk()->assertSee('未登録');
    }

    public function test_another_user_cannot_edit_update_or_delete_a_book(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($owner)->create();

        $this->actingAs($other)->get("/books/{$book->id}/edit")->assertForbidden();
        $this->put("/books/{$book->id}", [])->assertForbidden();
        $this->delete("/books/{$book->id}")->assertForbidden();
    }

    public function test_owner_can_delete_a_book_and_its_dependent_records(): void
    {
        $owner = User::factory()->create();
        $liker = User::factory()->create();
        $book = Book::factory()->for($owner)->create();
        $genre = Genre::factory()->create();
        $book->genres()->attach($genre);
        $review = Review::factory()->for($book)->create();
        $book->favoritedByUsers()->attach($liker);
        $review->likedByUsers()->attach($liker);

        $this->actingAs($owner)->delete("/books/{$book->id}")
            ->assertRedirect(route('books.index'))
            ->assertSessionHas('success', '書籍を削除しました。');

        $this->assertDatabaseMissing('books', ['id' => $book->id]);
        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('book_genre', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('favorites', ['book_id' => $book->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $review->id]);
    }

    public function test_authorization_and_not_found_pages_are_japanese(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->for($owner)->create();

        $this->actingAs($other)->get("/books/{$book->id}/edit")
            ->assertForbidden()->assertSee('この操作を行う権限がありません');
        $this->get('/books/999999')->assertNotFound()->assertSee('ページが見つかりません');
    }

    public function test_genre_deleted_after_validation_returns_a_genre_error_instead_of_a_server_error(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();
        $genre = Genre::factory()->create();

        // 入力チェックの後、ジャンルを紐付ける前に、別の利用者がジャンルを削除した状況を再現する
        Book::saved(function () use (&$genre): void {
            Genre::whereKey($genre->id)->delete();
        });

        try {
            $this->actingAs($user)->from(route('books.create'))
                ->post('/books', $this->validBookData([$genre->id]))
                ->assertRedirect(route('books.create'))
                ->assertSessionHasErrors(['genres' => '選択されたジャンルは存在しません。']);
            $this->assertDatabaseCount('books', 1);

            $genre = Genre::factory()->create();

            $this->actingAs($user)->from(route('books.edit', $book))
                ->put(route('books.update', $book), $this->validBookData([$genre->id], ['isbn' => $book->isbn, 'title' => '変更後のタイトル']))
                ->assertRedirect(route('books.edit', $book))
                ->assertSessionHasErrors(['genres' => '選択されたジャンルは存在しません。']);
            $this->assertNotSame('変更後のタイトル', $book->fresh()->title);
        } finally {
            Book::flushEventListeners();
        }
    }

    private function validBookData(array $genreIds, array $overrides = []): array
    {
        return array_replace([
            'title' => 'A book',
            'author' => 'An author',
            'isbn' => '9784000000042',
            'published_date' => '2024-01-31',
            'description' => null,
            'image_url' => null,
            'genres' => $genreIds,
        ], $overrides);
    }
}
