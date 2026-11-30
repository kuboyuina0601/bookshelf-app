<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class UpdateGenreRequest extends StoreGenreRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['name'] = array_map(
            fn (mixed $rule): mixed => $rule === 'unique:genres,name' ? Rule::unique('genres', 'name')->ignore($this->route('genre')) : $rule,
            $rules['name'],
        );

        return $rules;
    }
}
