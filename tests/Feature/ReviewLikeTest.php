<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewLikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_when_liking_a_review(): void
    {
        $review = Review::factory()->create();

        $this->post(route('reviews.like', $review))->assertRedirect('/login');
    }

    public function test_like_route_toggles_like_and_redirects_back_without_flash(): void
    {
        $user = User::factory()->create();
        $review = Review::factory()->create();
        $previousUrl = route('books.show', $review->book);

        $this->actingAs($user)->from($previousUrl)->post(route('reviews.like', $review))
            ->assertRedirect($previousUrl)->assertSessionMissing('success');
        $this->assertDatabaseHas('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);

        $this->actingAs($user)->from($previousUrl)->post(route('reviews.like', $review))
            ->assertRedirect($previousUrl)->assertSessionMissing('success');
        $this->assertDatabaseMissing('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);

        $this->actingAs($user)->from($previousUrl)->post(route('reviews.like', $review));
        $this->assertDatabaseHas('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);
    }

    public function test_user_can_like_their_own_review(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $review = Review::factory()->for($user)->for($book)->create();

        $this->actingAs($user)->post(route('reviews.like', $review))
            ->assertRedirect();

        $this->assertDatabaseHas('review_likes', ['user_id' => $user->id, 'review_id' => $review->id]);
    }

    public function test_non_numeric_and_missing_review_ids_return_not_found(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/reviews/not-a-number/like')->assertNotFound();
        $this->actingAs($user)->post('/reviews/999999/like')->assertNotFound();
    }
}
