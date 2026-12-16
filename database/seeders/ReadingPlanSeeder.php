<?php

namespace Database\Seeders;

use App\Enums\ReadingPlanStatus;
use App\Models\Book;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class ReadingPlanSeeder extends Seeder
{
    public function run(): void
    {
        $yamada = User::where('email', 'yamada@example.com')->first();
        $suzuki = User::where('email', 'suzuki@example.com')->first();
        $books = Book::orderBy('id')->take(6)->get();

        if (! $yamada || ! $suzuki || $books->count() < 6) {
            return;
        }

        $today = Carbon::today();
        $plansByUser = [
            $yamada->id => [
                [0, 3, ReadingPlanStatus::InProgress, null],
                [1, 0, ReadingPlanStatus::InProgress, null],
                [2, -3, ReadingPlanStatus::InProgress, null],
                [3, 7, ReadingPlanStatus::InProgress, null],
                [4, -10, ReadingPlanStatus::Completed, $today->copy()->subDays(5)],
            ],
            $suzuki->id => [
                [5, 5, ReadingPlanStatus::InProgress, null],
            ],
        ];

        foreach ($plansByUser as $userId => $plans) {
            $user = $userId === $yamada->id ? $yamada : $suzuki;
            if ($user->readingPlans()->exists()) {
                continue;
            }

            foreach ($plans as [$bookIndex, $targetOffset, $status, $completedAt]) {
                $user->readingPlans()->create([
                    'book_id' => $books[$bookIndex]->id,
                    'target_date' => $today->copy()->addDays($targetOffset),
                    'status' => $status,
                    'completed_at' => $completedAt,
                ]);
            }
        }
    }
}
