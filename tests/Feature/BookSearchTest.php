<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Genre;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookSearchTest extends TestCase
{
    use RefreshDatabase;

    /** タイトル・著者の部分一致検索と英字の大小文字を確認する。 */
    public function test_keyword_search_matches_title_author_partially_and_ignores_case(): void
    {
        $title = Book::factory()->create(['title' => 'Clean Architecture']);
        $author = Book::factory()->create(['title' => 'Other', 'author' => 'clean writer']);
        Book::factory()->create(['title' => 'Unrelated', 'author' => 'Someone']);

        $this->get('/books?keyword=LEAN')->assertOk()
            ->assertSee($title->title)->assertSee($author->author)->assertDontSee('Unrelated');
    }

    /** LIKE記号を文字として扱い、該当なしを表示することを確認する。 */
    public function test_wildcards_are_searched_as_literal_characters_and_no_match_is_empty(): void
    {
        $percent = Book::factory()->create(['title' => '100% Guide']);
        $underscore = Book::factory()->create(['title' => 'A_B']);
        $backslash = Book::factory()->create(['title' => 'C\\D']);
        Book::factory()->create(['title' => 'ABC']);

        $this->get('/books?keyword=%25')->assertOk()->assertSee($percent->title)->assertDontSee('ABC');
        $this->get('/books?keyword=A_B')->assertOk()->assertSee($underscore->title)->assertDontSee('ABC');
        $this->get('/books?keyword=C%5CD')->assertOk()->assertSee($backslash->title)->assertDontSee('ABC');
        $this->get('/books?keyword=missing')->assertOk()->assertSee('検索結果: 0件')
            ->assertSee('書籍が見つかりませんでした。');
    }

    /** ジャンル単独とキーワード併用の絞り込みを確認する。 */
    public function test_genre_and_combined_keyword_filters_work(): void
    {
        $wanted = Genre::factory()->create();
        $other = Genre::factory()->create();
        $match = Book::factory()->create(['title' => 'Searchable']);
        $wrongGenre = Book::factory()->create(['title' => 'Searchable elsewhere']);
        $wrongKeyword = Book::factory()->create(['title' => 'Different']);
        $match->genres()->attach($wanted);
        $wrongGenre->genres()->attach($other);
        $wrongKeyword->genres()->attach($wanted);

        $this->get('/books?genre='.$wanted->id)->assertOk()->assertSee($match->title)->assertSee($wrongKeyword->title)->assertDontSee($wrongGenre->title);
        $this->get('/books?keyword=Search&genre='.$wanted->id)->assertOk()->assertSee($match->title)
            ->assertDontSee($wrongKeyword->title)->assertDontSee($wrongGenre->title);
        $this->get('/books?genre=999999')->assertOk()->assertSee('検索結果: 0件');
    }

    /** 不正な値を無視し、既定の並び順へ戻ることを確認する。 */
    public function test_invalid_filters_are_ignored_and_invalid_sorts_use_newest(): void
    {
        $old = Book::factory()->create(['title' => 'Old', 'created_at' => now()->subDay()]);
        $new = Book::factory()->create(['title' => 'New', 'created_at' => now()]);

        collect(['abc', ['1']])->each(fn (mixed $genre) => $this->get('/books?'.http_build_query(['genre' => $genre]))
            ->assertOk()->assertSee($old->title)->assertSee($new->title));
        collect(['invalid', 'latest'])->each(fn (string $sort) => $this->get('/books?sort='.$sort)
            ->assertOk()->assertSeeInOrder([$new->title, $old->title]));
        $this->get('/books?keyword[]=term')->assertOk()->assertSee($old->title)->assertSee($new->title);
        $this->get('/books?sort[]=title')->assertOk()->assertSeeInOrder([$new->title, $old->title]);
        $this->get('/books?keyword='.str_repeat('a', 256))->assertOk()->assertSee($old->title)->assertSee($new->title);
    }

    /** 古い順とタイトル順の同順位をID順にすることを確認する。 */
    public function test_oldest_and_title_sort_use_id_as_tie_breaker(): void
    {
        $time = now();
        $first = Book::factory()->create(['title' => 'Same', 'created_at' => $time]);
        $second = Book::factory()->create(['title' => 'Same', 'created_at' => $time]);
        $older = Book::factory()->create(['title' => 'Zed', 'created_at' => $time->copy()->subDay()]);

        $this->get('/books?sort=oldest')->assertOk()->assertSeeInOrder([$older->title, $first->title, $second->title]);
        $this->get('/books?sort=title')->assertOk()->assertSeeInOrder([$first->title, $second->title, $older->title]);
    }

    /** 評価、レビュー数、IDの順と未評価書籍の末尾配置を確認する。 */
    public function test_rating_sort_orders_average_then_review_count_then_id_and_places_unreviewed_last(): void
    {
        $user = User::factory()->create();
        $lowId = Book::factory()->create(['title' => 'Same rating A']);
        $moreReviews = Book::factory()->create(['title' => 'Same rating B']);
        $sameAverageAndCount = Book::factory()->create(['title' => 'Same rating C']);
        $higher = Book::factory()->create(['title' => 'Higher']);
        $unreviewed = Book::factory()->create(['title' => 'Unreviewed']);
        Review::factory()->for($lowId)->create(['user_id' => $user->id, 'rating' => 4]);
        Review::factory()->for($sameAverageAndCount)->create(['user_id' => $user->id, 'rating' => 4]);
        collect([4, 4])->each(fn (int $rating) => Review::factory()->for($moreReviews)
            ->create(['user_id' => $user->id, 'rating' => $rating]));
        Review::factory()->for($higher)->create(['user_id' => $user->id, 'rating' => 5]);

        $this->get('/books?sort=rating')->assertOk()->assertSeeInOrder([
            $higher->title, $moreReviews->title, $lowId->title, $sameAverageAndCount->title, $unreviewed->title,
        ]);
    }

    /** ページリンクに検索条件を保ち、範囲外ページを404にすることを確認する。 */
    public function test_pagination_keeps_conditions_and_out_of_range_page_is_not_found(): void
    {
        $genre = Genre::factory()->create();
        collect(range(1, 11))->map(fn (int $number): Book => Book::factory()->create([
            'title' => "Result {$number}", 'created_at' => now()->addSeconds($number),
        ]))->each(fn (Book $book) => $book->genres()->attach($genre));

        $this->get('/books?keyword=Result&genre='.$genre->id.'&sort=oldest')->assertOk()
            ->assertSee('keyword=Result&amp;genre='.$genre->id.'&amp;sort=oldest&amp;page=2', false);
        $this->get('/books?keyword=Result&genre='.$genre->id.'&sort=oldest&page=3')->assertNotFound();
    }

    /** 検索結果件数の表示条件とジャンル選択肢を確認する。 */
    public function test_result_count_and_genre_options_follow_search_state(): void
    {
        $genre = Genre::factory()->create(['name' => 'Mystery']);
        Book::factory()->create(['title' => 'Visible']);

        $this->get('/books')->assertOk()->assertDontSee('検索結果:')->assertSee('Mystery');
        $this->get('/books?sort=title')->assertOk()->assertDontSee('検索結果:');
        $this->get('/books?keyword=Visible')->assertOk()->assertSee('検索結果: 1件');
        $this->get('/books?genre='.$genre->id)->assertOk()->assertSee('検索結果: 0件');
    }
}
