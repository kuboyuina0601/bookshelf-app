<?php

namespace App\Services;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class ReadingReportService
{
    /** ユーザーのレビューから読書レポートを作成する。
     *
     * @return array{summary: array{total_reviews: int, books_read: int, average_rating: float}, rating_distribution: Collection<int, int>, top_rated_books: list<array{id: int, title: string, author: ?string, rating: int}>, genre_ratings: list<array{id: int, name: string, average_rating: float, count: int}>}
     */
    public function build(User $user): array
    {
        /** @var EloquentCollection<int, Review> $reviews */
        $reviews = $user->reviews()->with(['book.genres'])->get();

        return [
            'summary' => $this->summary($reviews),
            'rating_distribution' => $this->ratingDistribution($reviews),
            'top_rated_books' => $this->topRatedBooks($reviews),
            'genre_ratings' => $this->genreRatings($reviews),
        ];
    }

    /** レビュー数、書籍数、平均評価を返す。
     * @param  EloquentCollection<int, Review>  $reviews
     * @return array{total_reviews: int, books_read: int, average_rating: float}
     */
    private function summary(EloquentCollection $reviews): array
    {
        return [
            'total_reviews' => $reviews->count(),
            'books_read' => $reviews->pluck('book_id')->unique()->count(),
            'average_rating' => $reviews->isEmpty() ? 0.0 : (float) $reviews->avg('rating'),
        ];
    }

    /** 評価1から5までの件数を返す。
     * @param  EloquentCollection<int, Review>  $reviews
     * @return Collection<int, int>
     */
    private function ratingDistribution(EloquentCollection $reviews): Collection
    {
        $counts = $reviews->countBy('rating');

        return collect(range(1, 5))->map(fn (int $rating): int => (int) $counts->get($rating, 0));
    }

    /** 最新レビューが4以上の書籍を評価順に返す。
     * @param  EloquentCollection<int, Review>  $reviews
     * @return list<array{id: int, title: string, author: ?string, rating: int}>
     */
    private function topRatedBooks(EloquentCollection $reviews): array
    {
        return $reviews->groupBy('book_id')
            // 書籍ごとに最新のレビュー（投稿日時が新しく、同じ日時ならIDが大きいもの）を使う
            ->map(fn (Collection $bookReviews): Review => $bookReviews
                ->sort(fn (Review $left, Review $right): int => [$right->created_at->getTimestamp(), $right->id] <=> [$left->created_at->getTimestamp(), $left->id])
                ->first())
            ->filter(fn (Review $review): bool => $review->rating >= 4)
            ->sort(fn (Review $left, Review $right): int => [$right->rating, $left->book_id] <=> [$left->rating, $right->book_id])
            ->take(5)
            ->map(fn (Review $review): array => [
                'id' => (int) $review->book->id,
                'title' => $review->book->title,
                'author' => $review->book->author,
                'rating' => (int) $review->rating,
            ])
            ->values()
            ->all();
    }

    /** ジャンル別の平均評価とレビュー件数を返す。
     * @param  EloquentCollection<int, Review>  $reviews
     * @return list<array{id: int, name: string, average_rating: float, count: int}>
     */
    private function genreRatings(EloquentCollection $reviews): array
    {
        return $reviews->flatMap(fn (Review $review): Collection => $review->book->genres
            ->map(fn ($genre): array => ['genre' => $genre, 'rating' => (int) $review->rating]))
            ->groupBy(fn (array $entry): int => (int) $entry['genre']->id)
            ->map(fn (Collection $entries): array => [
                'id' => (int) $entries->first()['genre']->id,
                'name' => $entries->first()['genre']->name,
                'average_rating' => (float) $entries->avg('rating'),
                'count' => $entries->count(),
            ])
            ->sort(fn (array $left, array $right): int => [$right['average_rating'], $right['count'], $left['id']] <=> [$left['average_rating'], $left['count'], $right['id']])
            ->take(5)
            ->values()
            ->all();
    }
}
