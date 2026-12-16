<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_posting_a_review(): void
    {
        $book = Book::factory()->create();

        $this->post(route('reviews.store', $book), ['rating' => 4])->assertRedirect('/login');
    }

    public function test_guest_is_redirected_to_login_when_editing_updating_or_deleting_a_review(): void
    {
        $review = Review::factory()->create();

        $this->get(route('reviews.edit', $review))->assertRedirect('/login');
        $this->put(route('reviews.update', $review), ['rating' => 1])->assertRedirect('/login');
        $this->delete(route('reviews.destroy', $review))->assertRedirect('/login');
        $this->assertDatabaseHas('reviews', ['id' => $review->id]);
    }

    public function test_comment_must_be_a_string_and_rating_is_stored_as_its_value(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->actingAs($user)->post(route('reviews.store', $book), ['rating' => 3, 'comment' => ['x']])
            ->assertSessionHasErrors(['comment' => 'コメントは文字列で入力してください。']);

        $this->actingAs($user)->post(route('reviews.store', $book), ['rating' => '5', 'comment' => 'Good'])->assertSessionHasNoErrors();
        $this->assertSame('5', DB::table('reviews')->where('book_id', $book->id)->value('rating'));
    }

    public function test_user_can_post_a_review_with_comment(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->actingAs($user)->post(route('reviews.store', $book), ['rating' => '4', 'comment' => 'Great book'])
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを投稿しました。');

        $this->assertDatabaseHas('reviews', [
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => 4,
            'comment' => 'Great book',
        ]);
        $this->assertIsInt(Review::firstOrFail()->rating);

        $anotherBook = Book::factory()->create();
        $this->actingAs($user)->post(route('reviews.store', $anotherBook), ['rating' => 3, 'comment' => 'Another review'])
            ->assertRedirect(route('books.show', $anotherBook));
        $this->assertDatabaseHas('reviews', ['book_id' => $anotherBook->id, 'comment' => 'Another review']);
    }

    public function test_empty_comment_is_rejected_and_nothing_is_saved(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();

        $this->actingAs($user)->post(route('reviews.store', $book), ['rating' => 4, 'comment' => ''])
            ->assertSessionHasErrors(['comment' => 'コメントは必須です。']);

        $this->assertDatabaseCount('reviews', 0);
    }

    public function test_review_validation_uses_japanese_messages(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $url = route('reviews.store', $book);

        foreach ([
            [[], '評価を選択してください。'],
            [['rating' => 0], '評価は1から5の間で指定してください。'],
            [['rating' => 6], '評価は1から5の間で指定してください。'],
            [['rating' => 'abc'], '評価は整数で指定してください。'],
        ] as [$data, $message]) {
            $this->actingAs($user)->post($url, $data)->assertSessionHasErrors(['rating' => $message]);
        }

        $this->actingAs($user)->post($url, ['rating' => 4, 'comment' => str_repeat('a', 1001)])
            ->assertSessionHasErrors(['comment' => 'コメントは1000文字以内で入力してください。']);

        $this->actingAs($user)->post($url, ['rating' => 4, 'comment' => 'First'])->assertSessionHasNoErrors();
        $this->actingAs($user)->post($url, ['rating' => 5, 'comment' => 'Second'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('reviews', 2);
    }

    public function test_user_can_review_a_book_they_registered(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->for($user)->create();

        $this->actingAs($user)->post(route('reviews.store', $book), ['rating' => 5, 'comment' => 'My book'])
            ->assertRedirect(route('books.show', $book));

        $this->assertDatabaseHas('reviews', ['user_id' => $user->id, 'book_id' => $book->id]);
    }

    public function test_owner_can_edit_update_and_delete_review(): void
    {
        $owner = User::factory()->create();
        $liker = User::factory()->create();
        $book = Book::factory()->create();
        $review = Review::factory()->for($owner)->for($book)->create(['rating' => 3, 'comment' => 'Original']);
        $review->likedByUsers()->attach($liker);

        $this->actingAs($owner)->get(route('reviews.edit', $review))
            ->assertOk()->assertSee($book->title);

        $this->actingAs($owner)->put(route('reviews.update', $review), [
            'rating' => 5,
            'comment' => 'Updated',
            'user_id' => $liker->id,
            'book_id' => Book::factory()->create()->id,
        ])->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを更新しました。');

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => 'Updated',
        ]);

        $this->actingAs($owner)->delete(route('reviews.destroy', $review))
            ->assertRedirect(route('books.show', $book))
            ->assertSessionHas('success', 'レビューを削除しました。');

        $this->assertDatabaseMissing('reviews', ['id' => $review->id]);
        $this->assertDatabaseMissing('review_likes', ['review_id' => $review->id]);
    }

    public function test_another_user_cannot_edit_update_or_delete_a_review(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $review = Review::factory()->for($owner)->create();

        $this->actingAs($other)->get(route('reviews.edit', $review))->assertForbidden();
        $this->actingAs($other)->put(route('reviews.update', $review), [])->assertForbidden();
        $this->actingAs($other)->delete(route('reviews.destroy', $review))->assertForbidden();
    }

    public function test_book_detail_displays_review_comment_and_author(): void
    {
        $user = User::factory()->create(['name' => 'Review Author']);
        $book = Book::factory()->create();
        Review::factory()->for($user)->for($book)->create(['comment' => 'A visible review']);

        $this->get(route('books.show', $book))->assertOk()
            ->assertSee('A visible review')->assertSee('Review Author');
    }
}
