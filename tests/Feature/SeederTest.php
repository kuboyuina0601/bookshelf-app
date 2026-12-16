<?php

namespace Tests\Feature;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\Genre;
use App\Models\ReadingPlan;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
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
        $this->assertGreaterThanOrEqual(22, DB::table('reviews')->count());
        $this->assertLessThanOrEqual(44, DB::table('reviews')->count());
        $this->assertDatabaseCount('reading_plans', 6);
        $this->assertDatabaseCount('book_genre', 16);

        foreach (DB::table('users')->pluck('password') as $password) {
            $this->assertTrue(Hash::check('password', $password));
        }
        $seededUserIds = DB::table('users')->pluck('id');
        $this->assertSame(11, DB::table('books')->whereIn('user_id', $seededUserIds)->count());

        $books = Book::with(['user', 'genres', 'reviews.likedByUsers'])->orderBy('isbn')->get();
        $this->assertCount(11, $books);

        foreach ($books as $book) {
            $this->assertContains($book->user->email, ['yamada@example.com', 'suzuki@example.com', 'tanaka@example.com', 'sato@example.com', 'takahashi@example.com']);
            $this->assertMatchesRegularExpression('~^https://placehold\.co/200x300/e2e8f0/475569\?text=(?:[1-9]|10|11)$~', $book->image_url);
            $this->assertGreaterThanOrEqual(2, $book->reviews->count());
            $this->assertLessThanOrEqual(4, $book->reviews->count());
            $this->assertCount($book->reviews->count(), $book->reviews->pluck('user_id')->unique());

            foreach ($book->reviews as $review) {
                $this->assertGreaterThanOrEqual(1, $review->rating);
                $this->assertLessThanOrEqual(5, $review->rating);
                $comments = [
                    1 => ['残念ながら合いませんでした。', '期待と違いました。'],
                    2 => ['少し期待外れでした。', '内容が薄い印象。', 'もう少し深掘りしてほしかった。'],
                    3 => ['普通でした。', '可もなく不可もなく。', '期待したほどではなかった。'],
                    4 => ['とても参考になりました。', '読みやすくておすすめです。', '期待通りの内容でした。'],
                    5 => ['素晴らしい本でした！', '人生が変わりました。', '何度も読み返しています。'],
                ];
                $this->assertContains($review->comment, $comments[$review->rating]);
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

        $this->assertSame(6, ReadingPlan::count());
        $today = Carbon::today();
        $yamada = User::where('email', 'yamada@example.com')->firstOrFail();
        $suzuki = User::where('email', 'suzuki@example.com')->firstOrFail();
        $yamadaPlans = $yamada->readingPlans()->orderBy('id')->get();
        $this->assertCount(5, $yamadaPlans);
        $this->assertSame([
            [$today->copy()->addDays(3)->toDateString(), ReadingPlanStatus::InProgress],
            [$today->toDateString(), ReadingPlanStatus::InProgress],
            [$today->copy()->subDays(3)->toDateString(), ReadingPlanStatus::InProgress],
            [$today->copy()->addDays(7)->toDateString(), ReadingPlanStatus::InProgress],
            [$today->copy()->subDays(10)->toDateString(), ReadingPlanStatus::Completed],
        ], $yamadaPlans->map(fn ($plan) => [$plan->target_date->toDateString(), $plan->status])->all());
        $this->assertSame($today->copy()->subDays(5)->toDateString(), $yamadaPlans[4]->completed_at->toDateString());
        $this->assertSame($today->copy()->addDays(5)->toDateString(), $suzuki->readingPlans()->firstOrFail()->target_date->toDateString());
        $this->assertSame(6, ReadingPlan::distinct('book_id')->count('book_id'));
        $this->assertSame(0, DB::table('reviews')->whereNull('comment')->count());
        $this->assertSame(0, DB::table('review_likes')->join('reviews', 'reviews.id', '=', 'review_likes.review_id')
            ->whereColumn('review_likes.user_id', 'reviews.user_id')->count());

        $counts = collect(['users', 'genres', 'books', 'reviews', 'book_genre', 'favorites', 'review_likes', 'reading_plans'])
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
        Review::create(['user_id' => $newUser->id, 'book_id' => Book::first()->id, 'rating' => 5, 'comment' => '追加レビュー']);
        $book = Book::where('isbn', '9784873115658')->firstOrFail();
        $book->genres()->sync(Genre::where('name', 'エッセイ')->pluck('id'));

        $this->seed();

        $this->assertDatabaseCount('review_likes', $likes);
        $this->assertSame(0, $newUser->likedReviews()->count());
        $this->assertSame(0, Review::has('likedByUsers', '>', 3)->count());
        $this->assertSame(['エッセイ'], $book->genres()->pluck('name')->all());
    }
}
