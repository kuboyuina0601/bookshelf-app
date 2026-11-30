<?php

namespace App\Http\Requests;

use Illuminate\Validation\Validator;

class UpdateReviewRequest extends StoreReviewRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('review'));
    }

    public function withValidator(Validator $validator): void
    {
        // レビュー更新では、同じ書籍に対する重複チェックは不要。
    }
}
