<?php

namespace Database\Seeders;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewLikeSeeder extends Seeder
{
    /**
     * レビューの並び順と固定のメールアドレスで、いいねするユーザーを決める。
     * 0〜3人を順に割り当て、レビューの投稿者は除く。
     */
    public function run(): void
    {
        $emails = array_column(UserSeeder::USERS, 1);
        $likesByEmail = [];

        foreach (ReviewSeeder::REVIEWS as $position => [$isbn, $authorEmail]) {
            $candidates = array_values(array_diff($emails, [$authorEmail]));
            $likeCount = min($position % 4, count($candidates));

            if ($likeCount === 0) {
                continue;
            }

            $review = Review::whereRelation('book', 'isbn', $isbn)
                ->whereRelation('user', 'email', $authorEmail)
                ->firstOrFail();

            for ($index = 0; $index < $likeCount; $index++) {
                $likesByEmail[$candidates[($position + $index) % count($candidates)]][] = $review->id;
            }
        }

        foreach ($likesByEmail as $email => $reviewIds) {
            User::where('email', $email)->firstOrFail()->likedReviews()->syncWithoutDetaching($reviewIds);
        }
    }
}
