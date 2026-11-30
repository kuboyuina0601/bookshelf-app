<?php

namespace App\Http\Requests;

class UpdateReviewRequest extends ReviewRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('review'));
    }
}
