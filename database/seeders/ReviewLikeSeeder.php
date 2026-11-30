<?php

namespace Database\Seeders;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewLikeSeeder extends Seeder
{
    private const MAX_LIKES = 3;

    /**
     * 各レビューに、投稿者以外の0〜3人のいいねをランダムに付ける。
     * いいねがすでにある場合は何もしない。
     */
    public function run(): void
    {
        if (Review::has('likedByUsers')->exists()) {
            return;
        }

        $users = User::all();

        foreach (Review::all() as $review) {
            $others = $users->where('id', '!=', $review->user_id);
            $likers = $others->random(fake()->numberBetween(0, min(self::MAX_LIKES, $others->count())));

            foreach ($likers as $liker) {
                $liker->likedReviews()->syncWithoutDetaching([$review->id]);
            }
        }
    }
}
