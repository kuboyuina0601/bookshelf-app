<?php

namespace App\Http\Requests;

use App\Models\Review;
use Illuminate\Validation\Validator;

class StoreReviewRequest extends ReviewRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('rating')) {
                return;
            }

            $book = $this->route('book');

            if (Review::where('user_id', $this->user()->id)->where('book_id', $book->id)->exists()) {
                $validator->errors()->add('rating', 'この書籍にはすでにレビューを投稿しています。');
            }
        });
    }
}
