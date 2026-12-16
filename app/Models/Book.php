<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Book extends Model
{
    use HasFactory;

    public const SORT_OPTIONS = ['newest', 'oldest', 'rating', 'title'];

    protected $casts = ['published_date' => 'date'];

    protected $fillable = [
        'user_id', 'title', 'author', 'isbn', 'published_date', 'description', 'image_url',
    ];

    /** タイトルまたは著者を部分一致で検索する。 */
    public function scopeSearchKeyword(Builder $query, ?string $keyword): void
    {
        if ($keyword === null || $keyword === '') {
            return;
        }

        $like = '%'.addcslashes($keyword, '\\%_').'%';
        $query->where(function (Builder $query) use ($like): void {
            $query->where('title', 'like', $like)->orWhere('author', 'like', $like);
        });
    }

    /** 指定されたジャンルに紐づく書籍に絞り込む。 */
    public function scopeInGenre(Builder $query, ?int $genreId): void
    {
        if ($genreId !== null) {
            $query->whereHas('genres', fn (Builder $genreQuery): Builder => $genreQuery->whereKey($genreId));
        }
    }

    /** 書籍一覧の並び順を指定する。 */
    public function scopeSortBy(Builder $query, string $sort): void
    {
        match ($sort) {
            'oldest' => $query->orderBy('created_at')->orderBy('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'rating' => $query->orderByRaw('CASE WHEN reviews_count = 0 THEN 1 ELSE 0 END')
                ->orderByDesc('reviews_avg_rating')->orderByDesc('reviews_count')->orderBy('id'),
            default => $query->orderByDesc('created_at')->orderBy('id'),
        };
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function genres(): BelongsToMany
    {
        return $this->belongsToMany(Genre::class)->withTimestamps();
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function readingPlans(): HasMany
    {
        return $this->hasMany(ReadingPlan::class);
    }

    public function favoritedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }
}
