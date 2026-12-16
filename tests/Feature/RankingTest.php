<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RankingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_the_ranking(): void
    {
        $this->get('/ranking')->assertOk();
    }

    public function test_books_are_ordered_by_average_rating_and_show_ratings_and_review_counts(): void
    {
        // 登録順（ID の順）とは逆の順位になるように作り、並べ替えを確認する
        $threeStarBook = Book::factory()->create(['title' => 'Ranking Three Star']);
        Review::factory()->for($threeStarBook)->create(['rating' => 3]);

        $fourAndHalfStarBook = Book::factory()->create(['title' => 'Ranking Four And Half Star']);
        Review::factory()->for($fourAndHalfStarBook)->create(['rating' => 4]);
        Review::factory()->for($fourAndHalfStarBook)->create(['rating' => 5]);

        $fiveStarBook = Book::factory()->create(['title' => 'Ranking Five Star']);
        Review::factory()->for($fiveStarBook)->create(['rating' => 5]);

        $this->get('/ranking')
            ->assertOk()
            ->assertSeeInOrder([
                $fiveStarBook->title,
                '5.00',
                '(1件のレビュー)',
                $fourAndHalfStarBook->title,
                '4.50',
                '(2件のレビュー)',
                '4.5',
                $threeStarBook->title,
                '3.00',
                '(1件のレビュー)',
                '3.0',
            ]);
    }

    public function test_ties_are_ordered_by_book_id_ascending(): void
    {
        $firstBook = Book::factory()->create(['title' => 'Ranking Tie First']);
        Review::factory()->for($firstBook)->create(['rating' => 4]);

        $secondBook = Book::factory()->create(['title' => 'Ranking Tie Second']);
        Review::factory()->for($secondBook)->create(['rating' => 4]);

        $this->get('/ranking')
            ->assertOk()
            ->assertSeeInOrder([$firstBook->title, $secondBook->title]);
    }

    public function test_equal_average_ratings_use_review_count_then_book_id(): void
    {
        $fewReviews = Book::factory()->create(['title' => 'Ranking Fewer Reviews']);
        Review::factory()->for($fewReviews)->create(['rating' => 4]);
        $sameCountLowerId = Book::factory()->create(['title' => 'Ranking Same Count Lower ID']);
        foreach ([3, 5] as $rating) {
            Review::factory()->for($sameCountLowerId)->create(['rating' => $rating]);
        }
        $sameCountHigherId = Book::factory()->create(['title' => 'Ranking Same Count Higher ID']);
        foreach ([3, 5] as $rating) {
            Review::factory()->for($sameCountHigherId)->create(['rating' => $rating]);
        }

        $this->get('/ranking')->assertOk()->assertSeeInOrder([
            $sameCountLowerId->title, $sameCountHigherId->title, $fewReviews->title,
        ]);
    }

    public function test_books_without_reviews_are_not_shown(): void
    {
        Book::factory()->create(['title' => 'Ranking Without Reviews']);

        $reviewedBook = Book::factory()->create(['title' => 'Ranking With Reviews']);
        Review::factory()->for($reviewedBook)->create(['rating' => 4]);

        $this->get('/ranking')
            ->assertOk()
            ->assertSee($reviewedBook->title)
            ->assertDontSee('Ranking Without Reviews');
    }

    public function test_a_book_with_one_review_is_included(): void
    {
        $book = Book::factory()->create(['title' => 'Ranking Single Review']);
        Review::factory()->for($book)->create(['rating' => 4]);

        $this->get('/ranking')
            ->assertOk()
            ->assertSee($book->title)
            ->assertSee('(1件のレビュー)');
    }

    public function test_only_the_top_ten_reviewed_books_are_shown(): void
    {
        // 評価の最も低い書籍を最初に作り、件数ではなく評価で上位10件に絞ることを確認する
        $lowestBook = Book::factory()->create(['title' => 'Ranking Eleventh Lowest']);
        Review::factory()->for($lowestBook)->create(['rating' => 1]);

        foreach (range(1, 10) as $number) {
            $book = Book::factory()->create(['title' => "Ranking Top {$number}"]);
            Review::factory()->for($book)->create(['rating' => 5]);
        }

        $response = $this->get('/ranking')->assertOk()->assertDontSee($lowestBook->title);

        $this->assertCount(10, $response->viewData('rankedBooks'));
    }

    public function test_empty_ranking_shows_a_message(): void
    {
        $this->get('/ranking')
            ->assertOk()
            ->assertSee('まだレビューが投稿された書籍がありません。');
    }
}
