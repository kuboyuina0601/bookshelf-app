<?php

namespace Tests\Unit\Models;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DatabaseLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_model_relations_are_wired_and_rating_is_an_integer(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create(['user_id' => $user->id]);
        $genre = Genre::factory()->create();
        $review = Review::factory()->create(['user_id' => $user->id, 'book_id' => $book->id, 'rating' => 4]);

        $book->genres()->attach($genre);
        $user->favoriteBooks()->attach($book);
        $user->likedReviews()->attach($review);

        $this->assertTrue($user->books->contains($book));
        $this->assertTrue($user->reviews->contains($review));
        $this->assertTrue($user->favoriteBooks->contains($book));
        $this->assertTrue($user->likedReviews->contains($review));
        $this->assertTrue($book->user->is($user));
        $this->assertTrue($book->genres->contains($genre));
        $this->assertTrue($book->reviews->contains($review));
        $this->assertTrue($book->favoritedByUsers->contains($user));
        $this->assertTrue($genre->books->contains($book));
        $this->assertTrue($review->user->is($user));
        $this->assertTrue($review->book->is($book));
        $this->assertTrue($review->likedByUsers->contains($user));
        $this->assertSame(4, $review->fresh()->rating);
    }

    public function test_reading_plan_casts_relations_and_cascade_deletes(): void
    {
        $user = User::factory()->create();
        $bookOwner = User::factory()->create();
        $book = Book::factory()->for($bookOwner)->create();
        $plan = ReadingPlan::factory()->for($user)->for($book)->create([
            'target_date' => '2026-12-20', 'completed_at' => '2026-12-19 12:00:00', 'status' => 'completed',
        ]);

        $this->assertSame('2026-12-20', $plan->fresh()->target_date->format('Y-m-d'));
        $this->assertSame('2026-12-19', $plan->fresh()->completed_at->format('Y-m-d'));
        $this->assertSame(ReadingPlanStatus::Completed, $plan->fresh()->status);
        $this->assertTrue($plan->user->is($user));
        $this->assertTrue($plan->book->is($book));
        $this->assertTrue($user->readingPlans->contains($plan));
        $this->assertTrue($book->readingPlans->contains($plan));

        $book->delete();
        $this->assertDatabaseMissing('reading_plans', ['id' => $plan->id]);

        $secondPlan = ReadingPlan::factory()->for($user)->for(Book::factory()->create())->create();
        $user->delete();
        $this->assertDatabaseMissing('reading_plans', ['id' => $secondPlan->id]);
    }

    public function test_models_allow_only_the_designed_mass_assignable_fields(): void
    {
        $user = User::factory()->create();
        $book = Book::create([
            'user_id' => $user->id,
            'title' => 'Title',
            'author' => 'Author',
            'isbn' => '9784000000000',
            'published_date' => '2024-01-31',
            'description' => 'Description',
            'image_url' => 'https://example.com/a.jpg',
            'id' => 900,
        ]);
        $genre = Genre::create(['name' => 'Novel', 'id' => 700]);
        $review = Review::create([
            'user_id' => $user->id,
            'book_id' => $book->id,
            'rating' => 5,
            'comment' => 'Good',
            'id' => 800,
        ]);

        $this->assertSame('2024-01-31', $book->fresh()->published_date->format('Y-m-d'));
        $this->assertSame('https://example.com/a.jpg', $book->image_url);
        $this->assertNotSame(900, $book->id);
        $this->assertSame('Novel', $genre->name);
        $this->assertNotSame(700, $genre->id);
        $this->assertSame('Good', $review->comment);
        $this->assertNotSame(800, $review->id);
        $this->assertSame('date', (new Book)->getCasts()['published_date']);
    }

    public function test_isbn_must_be_unique(): void
    {
        Book::factory()->create(['isbn' => '1234567890123']);
        $this->expectException(UniqueConstraintViolationException::class);
        Book::factory()->create(['isbn' => '1234567890123']);
    }

    public function test_genre_names_are_unique_only_when_they_match_exactly(): void
    {
        Genre::create(['name' => 'ハンド']);
        Genre::create(['name' => 'バンド']);
        Genre::create(['name' => 'Novel']);
        Genre::create(['name' => 'novel']);
        Genre::create(['name' => 'はんど']);
        Genre::create(['name' => 'Ｎｏｖｅｌ']);

        $this->assertDatabaseCount('genres', 6);
        $this->expectException(UniqueConstraintViolationException::class);
        Genre::create(['name' => 'Novel']);
    }

    public function test_unique_relationship_constraints_are_enforced(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $review = Review::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);
        $book->genres()->attach($genre);

        Review::factory()->create(['user_id' => $user->id, 'book_id' => $book->id]);
        $this->assertDatabaseCount('reviews', 2);

        $user->favoriteBooks()->attach($book);
        try {
            $user->favoriteBooks()->attach($book);
            $this->fail('Duplicate favorite was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('favorites', 1);
        }

        $other->likedReviews()->attach($review);
        try {
            $other->likedReviews()->attach($review);
            $this->fail('Duplicate like was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('review_likes', 1);
        }

        try {
            $book->genres()->attach($genre);
            $this->fail('Duplicate genre assignment was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('book_genre', 1);
        }
    }

    public function test_deleting_a_book_cascades_through_its_associations(): void
    {
        $user = User::factory()->create();
        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $review = Review::factory()->create(['book_id' => $book->id]);
        $book->genres()->attach($genre);
        $user->favoriteBooks()->attach($book);
        $user->likedReviews()->attach($review);

        $book->delete();

        $this->assertDatabaseCount('book_genre', 0);
        $this->assertDatabaseCount('reviews', 0);
        $this->assertDatabaseCount('favorites', 0);
        $this->assertDatabaseCount('review_likes', 0);
    }

    public function test_deleting_review_cascades_to_likes_and_deleting_used_genre_is_restricted(): void
    {
        $review = Review::factory()->create();
        $liker = User::factory()->create();
        $liker->likedReviews()->attach($review);
        $review->delete();
        $this->assertDatabaseCount('review_likes', 0);

        $book = Book::factory()->create();
        $genre = Genre::factory()->create();
        $book->genres()->attach($genre);
        $this->assertForeignKeyRestricts(fn () => $genre->delete());
        $this->assertDatabaseHas('genres', ['id' => $genre->id]);
    }

    public function test_deleting_user_cascades_to_owned_and_related_records(): void
    {
        $cases = [
            fn (User $user) => Book::factory()->create(['user_id' => $user->id]),
            fn (User $user) => Review::factory()->create(['user_id' => $user->id]),
            function (User $user) {
                $user->favoriteBooks()->attach(Book::factory()->create());
            },
            function (User $user) {
                $user->likedReviews()->attach(Review::factory()->create());
            },
        ];

        $user = User::factory()->create();
        foreach ($cases as $createRelationship) {
            $createRelationship($user);
        }
        $user->delete();
        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertDatabaseMissing('books', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('reviews', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('favorites', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('review_likes', ['user_id' => $user->id]);
    }

    public function test_book_title_collation_matches_the_keyword_search_contract(): void
    {
        $book = Book::factory()->create(['title' => 'ハンドブック']);

        $this->assertSame(0, Book::where('title', 'like', '%バンド%')->count());
        $this->assertSame(1, Book::where('title', 'like', '%はんど%')->count());

        $book->update(['title' => 'Clean Code']);
        $this->assertSame(1, Book::where('title', 'like', '%clean%')->count());
    }

    public function test_book_author_collation_matches_the_keyword_search_contract(): void
    {
        Book::factory()->create(['author' => 'ハンド太郎']);

        $this->assertSame(0, Book::where('author', 'like', '%バンド%')->count());
        $this->assertSame(1, Book::where('author', 'like', '%はんど%')->count());
        $this->assertSame(1, Book::where('author', 'like', '%ハンド%')->count());
    }

    public function test_rating_enum_values_are_ordered_for_comparison_and_average(): void
    {
        $book = Book::factory()->create();
        foreach ([2, 5, 5] as $rating) {
            Review::factory()->create(['book_id' => $book->id, 'rating' => $rating]);
        }

        $this->assertSame(2, Review::where('rating', '>=', 4)->count());
        $this->assertEqualsWithDelta(4.0, (float) Book::withAvg('reviews', 'rating')->find($book->id)->reviews_avg_rating, 0.001);
        $this->assertSame([2, 5, 5], Review::orderBy('id')->pluck('rating')->all());
    }

    public function test_rating_is_stored_as_the_given_value_not_the_enum_position(): void
    {
        foreach ([1, 3, 5, '4'] as $rating) {
            $review = Review::factory()->create(['rating' => $rating]);
            $this->assertSame((int) $rating, $review->fresh()->rating);
        }
    }

    private function assertForeignKeyRestricts(callable $delete): void
    {
        try {
            $delete();
            $this->fail('A row referenced by a foreign key was deleted.');
        } catch (QueryException $e) {
            $this->assertSame(1451, $e->errorInfo[1] ?? null, $e->getMessage());
        }
    }
}
