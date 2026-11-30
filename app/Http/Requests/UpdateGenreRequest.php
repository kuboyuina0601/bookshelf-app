<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateGenreRequest extends StoreGenreRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = ['bail', 'required', 'string', 'max:50', Rule::unique('genres', 'name')->ignore($this->route('genre'))];

        return $rules;
    }
}
