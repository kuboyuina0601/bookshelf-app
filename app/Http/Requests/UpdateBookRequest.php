<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateBookRequest extends StoreBookRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('book'));
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules['isbn'] = ['bail', 'required', 'string', 'digits:13', Rule::unique('books', 'isbn')->ignore($this->route('book'))];

        return $rules;
    }
}
