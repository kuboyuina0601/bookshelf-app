<?php

namespace Database\Factories;

use App\Models\Book;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /** @var array<int, list<string>> 評価ごとのコメント */
    private const COMMENTS = [
        1 => ['残念ながら合いませんでした。', '期待と違いました。'],
        2 => ['少し期待外れでした。', '内容が薄い印象。', 'もう少し深掘りしてほしかった。'],
        3 => ['普通でした。', '可もなく不可もなく。', '期待したほどではなかった。'],
        4 => ['とても参考になりました。', '読みやすくておすすめです。', '期待通りの内容でした。'],
        5 => ['素晴らしい本でした！', '人生が変わりました。', '何度も読み返しています。'],
    ];

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'book_id' => Book::factory(),
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fn (array $attributes) => fake()->randomElement(self::COMMENTS[(int) $attributes['rating']]),
        ];
    }
}
