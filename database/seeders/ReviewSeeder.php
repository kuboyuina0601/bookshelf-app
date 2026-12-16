<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Seeder;

class ReviewSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::all();

        foreach (Book::doesntHave('reviews')->orderBy('id')->get() as $book) {
            $reviewCount = fake()->numberBetween(2, 4);

            foreach ($users->random($reviewCount) as $user) {
                Review::factory()->for($book)->for($user)->create();
            }
        }
    }
}
