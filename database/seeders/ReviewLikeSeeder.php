<?php

namespace Database\Seeders;

use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewLikeSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::orderBy('id')->get();
        $likesByUser = [];

        foreach (Review::orderBy('id')->get() as $position => $review) {
            $likeCount = $position % 4;
            $reviewers = $users
                ->reject(fn (User $user) => $user->id === $review->user_id)
                ->values();

            for ($index = 0; $index < $likeCount; $index++) {
                $liker = $reviewers[($position + $index) % $reviewers->count()];
                $likesByUser[$liker->id][] = $review->id;
            }
        }

        foreach ($likesByUser as $userId => $reviewIds) {
            User::findOrFail($userId)->likedReviews()->syncWithoutDetaching($reviewIds);
        }
    }
}
