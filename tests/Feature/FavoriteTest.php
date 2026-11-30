<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_for_favorites_routes(): void
    {
        $book = Book::factory()->create();

        $this->get(route('favorites.index'))->assertRedirect('/login');
        $this->post(route('favorites.toggle', $book))->assertRedirect('/login');
    }

    public function test_toggle_adds_removes_and_readds_favorite_and_redirects_back_without_flash(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $previousUrl = route('books.show', $book);

        $this->actingAs($user)->from($previousUrl)->post(route('favorites.toggle', $book))
            ->assertRedirect($previousUrl)->assertSessionMissing('success');
        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);

        $this->actingAs($user)->from($previousUrl)->post(route('favorites.toggle', $book))
            ->assertRedirect($previousUrl)->assertSessionMissing('success');
        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);

        $this->actingAs($user)->post(route('favorites.toggle', $book));
        $this->assertDatabaseHas('favorites', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    public function test_book_detail_shows_favorite_button_state(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->actingAs($user)->get(route('books.show', $book))
            ->assertOk()->assertSee('お気に入りに追加')->assertDontSee('お気に入りから削除');

        $user->favoriteBooks()->attach($book->id);

        $this->actingAs($user->fresh())->get(route('books.show', $book))
            ->assertOk()->assertSee('お気に入りから削除')->assertDontSee('お気に入りに追加');
    }

    public function test_index_shows_only_current_users_favorites_in_favorite_order(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $first = Book::factory()->create(['title' => 'First favorite']);
        $second = Book::factory()->create(['title' => 'Second favorite']);
        $other = Book::factory()->create(['title' => 'Other user favorite']);

        $user->favoriteBooks()->attach($second->id, [
            'created_at' => '2025-01-02 00:00:00',
            'updated_at' => '2025-01-02 00:00:00',
        ]);
        $user->favoriteBooks()->attach($first->id, [
            'created_at' => '2025-01-01 00:00:00',
            'updated_at' => '2025-01-01 00:00:00',
        ]);
        $otherUser->favoriteBooks()->attach($other->id);

        $this->actingAs($user)->get(route('favorites.index'))
            ->assertOk()
            ->assertSeeInOrder(['First favorite', 'Second favorite'])
            ->assertDontSee('Other user favorite');
    }

    public function test_index_paginates_ten_favorites_per_page(): void
    {
        $user = User::factory()->create();
        $books = collect(range(1, 11))->map(fn (int $number) => Book::factory()->create(['title' => sprintf('お気に入り書籍%02d', $number)]));

        foreach ($books as $index => $book) {
            $createdAt = now()->addSeconds($index);
            $user->favoriteBooks()->attach($book->id, ['created_at' => $createdAt, 'updated_at' => $createdAt]);
        }

        $this->actingAs($user)->get(route('favorites.index'))
            ->assertOk()->assertSee($books[0]->title)->assertDontSee($books[10]->title);
        $this->actingAs($user)->get(route('favorites.index', ['page' => 2]))
            ->assertOk()->assertSee($books[10]->title);
    }

    public function test_empty_index_shows_empty_message(): void
    {
        $this->actingAs(User::factory()->create())->get(route('favorites.index'))
            ->assertOk()->assertSee('お気に入りに登録された書籍はありません。');
    }

    public function test_out_of_range_page_redirects_to_last_page(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(11)->create();

        foreach ($books as $book) {
            $user->favoriteBooks()->attach($book->id);
        }

        $this->actingAs($user)->get(route('favorites.index', ['page' => 3]))
            ->assertRedirect(route('favorites.index', ['page' => 2]));
    }

    public function test_page_two_with_ten_favorites_redirects_to_page_one(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(10)->create();

        foreach ($books as $book) {
            $user->favoriteBooks()->attach($book->id);
        }

        $this->actingAs($user)->get(route('favorites.index', ['page' => 2]))
            ->assertRedirect(route('favorites.index', ['page' => 1]));
    }

    public function test_non_numeric_book_id_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())->post('/books/abc/favorites')->assertNotFound();
    }

    public function test_removing_the_last_favorite_on_page_two_returns_to_page_one(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(11)->create();

        foreach ($books as $index => $book) {
            $createdAt = now()->addSeconds($index);
            $user->favoriteBooks()->attach($book->id, ['created_at' => $createdAt, 'updated_at' => $createdAt]);
        }

        $pageTwo = route('favorites.index', ['page' => 2]);

        $this->actingAs($user)->from($pageTwo)->post(route('favorites.toggle', $books[10]))
            ->assertRedirect($pageTwo);

        $this->actingAs($user)->get($pageTwo)->assertRedirect(route('favorites.index', ['page' => 1]));
        $this->assertSame(10, $user->favoriteBooks()->count());
    }
}
