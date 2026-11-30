<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    private const TOTAL = 32;

    private const MIN_PER_BOOK = 2;

    private const MAX_PER_BOOK = 4;

    /**
     * レビューがない書籍に、2〜4件ずつ合計32件のレビューを作成する。
     */
    public function run(): void
    {
        $books = Book::doesntHave('reviews')->orderBy('id')->get();
        $users = User::all();
        $reviewCounts = $this->reviewCounts($books->count());

        foreach ($books->values() as $index => $book) {
            foreach ($users->random($reviewCounts[$index]) as $user) {
                Review::factory()->forSeeding()->for($book)->for($user)->create();
            }
        }
    }

    /**
     * 書籍ごとの件数を、合計が32件になるようにランダムに配分する。
     *
     * @return list<int>
     */
    private function reviewCounts(int $bookCount): array
    {
        $counts = array_fill(0, $bookCount, self::MIN_PER_BOOK);
        $extra = max(0, min(self::TOTAL - self::MIN_PER_BOOK * $bookCount, (self::MAX_PER_BOOK - self::MIN_PER_BOOK) * $bookCount));

        while ($extra > 0) {
            $index = fake()->numberBetween(0, $bookCount - 1);
            if ($counts[$index] < self::MAX_PER_BOOK) {
                $counts[$index]++;
                $extra--;
            }
        }

        return $counts;
    }
}
