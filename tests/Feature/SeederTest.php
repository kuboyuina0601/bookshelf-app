<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_seeders_create_consistent_re_runnable_data(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 5);
        $this->assertDatabaseCount('genres', 10);
        $this->assertDatabaseCount('books', 11);
        $this->assertDatabaseCount('reviews', 32);
        $this->assertDatabaseCount('book_genre', 16);

        foreach (DB::table('users')->pluck('password') as $password) {
            $this->assertTrue(Hash::check('password', $password));
        }
        $this->assertSame(11, DB::table('books')->where('user_id', DB::table('users')->where('email', 'yamada@example.com')->value('id'))->count());

        $books = Book::with(['user', 'genres', 'reviews.likedByUsers'])->orderBy('isbn')->get();
        $this->assertCount(11, $books);

        foreach ($books as $book) {
            $this->assertSame('yamada@example.com', $book->user->email);
            $this->assertMatchesRegularExpression('~^https://placehold\.co/200x300/e2e8f0/475569\?text=(?:[1-9]|10|11)$~', $book->image_url);
            $this->assertGreaterThanOrEqual(2, $book->reviews->count());
            $this->assertLessThanOrEqual(4, $book->reviews->count());
            $this->assertCount($book->reviews->count(), $book->reviews->pluck('user_id')->unique());

            foreach ($book->reviews as $review) {
                $this->assertGreaterThanOrEqual(3, $review->rating);
                $this->assertLessThanOrEqual(5, $review->rating);
                $this->assertNotEmpty($review->comment);
                $this->assertLessThanOrEqual(3, $review->likedByUsers->count());
                $this->assertFalse($review->likedByUsers->contains('id', $review->user_id));
            }
        }

        foreach (DB::table('users')->pluck('id') as $userId) {
            $favorites = DB::table('favorites')->where('user_id', $userId)->count();
            $this->assertGreaterThanOrEqual(3, $favorites);
            $this->assertLessThanOrEqual(5, $favorites);
        }

        $expectedGenres = [
            '9784422100524' => ['ビジネス', '自己啓発'],
            '9784309226712' => ['歴史', '科学'],
            '9784822251468' => ['ビジネス', '歴史'],
        ];

        $isbnOrder = [
            '9784101010014', '9784422100524', '9784873115658', '9784863940246', '9784101010021', '9784309226712',
            '9784048930598', '9784478025819', '9784163902302', '9784822289607', '9784822251468',
        ];

        foreach ($isbnOrder as $index => $isbn) {
            $book = Book::where('isbn', $isbn)->firstOrFail();
            $this->assertSame('https://placehold.co/200x300/e2e8f0/475569?text='.($index + 1), $book->image_url);
            $this->assertNotEmpty($book->description);
        }

        foreach ($expectedGenres as $isbn => $genres) {
            $actual = Book::where('isbn', $isbn)->firstOrFail()->genres->pluck('name')->sort()->values()->all();
            sort($genres);
            $this->assertSame($genres, $actual);
        }

        $this->assertSame(32, Review::count());
        $this->assertSame([3, 4, 5], Review::query()->pluck('rating')->unique()->sort()->values()->all());
        $this->assertSame(0, DB::table('reviews')->whereNull('comment')->count());
        $this->assertSame(0, DB::table('review_likes')->join('reviews', 'reviews.id', '=', 'review_likes.review_id')
            ->whereColumn('review_likes.user_id', 'reviews.user_id')->count());
        $this->assertGreaterThan(0, Review::doesntHave('likedByUsers')->count());
        $this->assertGreaterThan(0, Review::has('likedByUsers', '=', 3)->count());

        $counts = collect(['users', 'genres', 'books', 'reviews', 'book_genre', 'favorites', 'review_likes'])
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->count()]);

        $this->seed();

        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
    }

    public function test_re_seeding_after_new_data_keeps_seeded_likes_and_user_books_unchanged(): void
    {
        $this->seed();
        $likes = DB::table('review_likes')->count();

        $newUser = User::factory()->create();
        Review::create(['user_id' => $newUser->id, 'book_id' => Book::first()->id, 'rating' => 5]);
        $book = Book::where('isbn', '9784873115658')->firstOrFail();
        $book->genres()->sync(Genre::where('name', 'エッセイ')->pluck('id'));

        $this->seed();

        $this->assertDatabaseCount('review_likes', $likes);
        $this->assertSame(0, $newUser->likedReviews()->count());
        $this->assertSame(0, Review::has('likedByUsers', '>', 3)->count());
        $this->assertSame(['エッセイ'], $book->genres()->pluck('name')->all());
    }
}
