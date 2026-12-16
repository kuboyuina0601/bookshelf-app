<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use App\Services\ReadingReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReadingReportTest extends TestCase
{
    use RefreshDatabase;

    /** 高評価書籍とジャンル別評価は最大5件で、同点時の順番が設計どおりになる。 */
    public function test_top_lists_are_limited_to_five_and_ties_follow_the_design(): void
    {
        $user = User::factory()->create();
        $books = Book::factory()->count(7)->create();
        $books->each(fn (Book $book) => Review::factory()->for($user)->for($book)->create(['rating' => 4]));
        Review::factory()->for($user)->for($books->last())->create(['rating' => 5]);

        // ジャンル6：書籍6（評価4と5）で平均4.5・2件
        // ジャンル0：書籍0と1で平均4.0・2件
        // ジャンル1〜4：書籍2〜5で平均4.0・1件ずつ。ジャンル5はレビューなし
        $genres = Genre::factory()->count(7)->create();
        $books[6]->genres()->attach($genres[6]);
        $books[0]->genres()->attach($genres[0]);
        $books[1]->genres()->attach($genres[0]);
        collect([1, 2, 3, 4])->each(fn (int $index) => $books[$index + 1]->genres()->attach($genres[$index]));

        $stats = app(ReadingReportService::class)->build($user);

        // 最新の評価が5の書籍が先頭、あとは評価4の書籍を書籍IDの昇順で4件
        $this->assertSame(
            [$books[6]->id, $books[0]->id, $books[1]->id, $books[2]->id, $books[3]->id],
            array_column($stats['top_rated_books'], 'id'),
        );
        // 平均の降順 → 件数の降順 → ジャンルIDの昇順で5件
        $this->assertSame(
            [$genres[6]->id, $genres[0]->id, $genres[1]->id, $genres[2]->id, $genres[3]->id],
            array_column($stats['genre_ratings'], 'id'),
        );
    }

    /** レビューが多くても、集計のクエリ数は増えない。 */
    public function test_report_does_not_run_queries_per_review(): void
    {
        $user = User::factory()->create();
        $queryCount = function () use ($user): int {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            app(ReadingReportService::class)->build($user);
            \DB::disableQueryLog();

            return count(\DB::getQueryLog());
        };

        Review::factory()->for($user)->create()->book->genres()->attach(Genre::factory()->create());
        $fewReviews = $queryCount();
        Review::factory()->count(10)->for($user)->create()
            ->each(fn (Review $review) => $review->book->genres()->attach(Genre::factory()->create()));

        $this->assertSame($fewReviews, $queryCount());
    }

    /** 未認証アクセスをログイン画面へ転送する。 */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reports.index'))->assertRedirect('/login');
    }

    /** レビューがない場合の集計値と画面の空状態を確認する。 */
    public function test_empty_report_has_zero_values_and_empty_states(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('reports.index'))
            ->assertOk()
            ->assertSee('0')
            ->assertSee('4星以上の書籍がありません')
            ->assertSee('ジャンルが設定された書籍のレビューがありません');

        $stats = app(ReadingReportService::class)->build($user);
        $this->assertSame(['total_reviews' => 0, 'books_read' => 0, 'average_rating' => 0.0], $stats['summary']);
        $this->assertSame([0, 0, 0, 0, 0], $stats['rating_distribution']->all());
        $this->assertSame([], $stats['top_rated_books']);
        $this->assertSame([], $stats['genre_ratings']);
    }

    /** 最新レビュー、本人限定集計、ジャンル集計の値とリンクを確認する。 */
    public function test_report_aggregates_the_users_reviews_with_latest_review_and_genre_rules(): void
    {
        $user = User::factory()->create();
        $firstGenre = Genre::factory()->create(['name' => 'First genre']);
        $secondGenre = Genre::factory()->create(['name' => 'Second genre']);
        $lowLatest = Book::factory()->create(['title' => 'Latest three']);
        $lowLatest->genres()->attach([$firstGenre->id, $secondGenre->id]);
        $highLatest = Book::factory()->create(['title' => 'Latest five']);
        $highLatest->genres()->attach([$firstGenre->id, $secondGenre->id]);
        $tie = Book::factory()->create(['title' => 'Tie five']);
        $tie->genres()->attach($firstGenre);

        Review::factory()->for($user)->for($lowLatest)->create(['rating' => 5, 'created_at' => '2026-01-01 00:00:00']);
        Review::factory()->for($user)->for($lowLatest)->create(['rating' => 3, 'created_at' => '2026-01-02 00:00:00']);
        Review::factory()->for($user)->for($highLatest)->create(['rating' => 3, 'created_at' => '2026-01-01 00:00:00']);
        Review::factory()->for($user)->for($highLatest)->create(['rating' => 5, 'created_at' => '2026-01-02 00:00:00']);
        Review::factory()->for($user)->for($tie)->create(['rating' => 5, 'created_at' => '2026-01-02 00:00:00']);
        Review::factory()->for(User::factory())->for($highLatest)->create(['rating' => 1]);

        $stats = app(ReadingReportService::class)->build($user);

        $this->assertSame(['total_reviews' => 5, 'books_read' => 3, 'average_rating' => 4.2], $stats['summary']);
        $this->assertSame([0, 0, 2, 0, 3], $stats['rating_distribution']->all());
        $this->assertSame([$highLatest->id, $tie->id], array_column($stats['top_rated_books'], 'id'));
        $this->assertSame([
            ['id' => $firstGenre->id, 'name' => 'First genre', 'average_rating' => 4.2, 'count' => 5],
            ['id' => $secondGenre->id, 'name' => 'Second genre', 'average_rating' => 4.0, 'count' => 4],
        ], $stats['genre_ratings']);

        $this->actingAs($user)->get(route('reports.index'))
            ->assertOk()
            ->assertSee($highLatest->title)
            ->assertSee($tie->title)
            ->assertDontSee($lowLatest->title)
            ->assertSee(route('books.show', $highLatest))
            ->assertSee(route('genres.show', $firstGenre));
    }
}
