<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Review extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'book_id', 'rating', 'comment'];

    protected $casts = ['rating' => 'integer'];

    /**
     * 評価は ENUM('1'〜'5') の列に文字列で保存する。
     * 整数のまま渡すと、MySQL は値ではなく選択肢の番号として扱うため。
     */
    protected function rating(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): ?string => $value === null ? null : (string) (int) $value,
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function likedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'review_likes')->withTimestamps();
    }
}
