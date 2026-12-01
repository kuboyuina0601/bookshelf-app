<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Validation\Rule;

class UpdateBookRequest extends StoreBookRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $book = $this->route('book');
        $rules['isbn'] = ['bail', 'required', 'string', 'digits:13', Rule::unique('books', 'isbn')->ignore($book)];
        $rules['user_id'][] = Rule::in([$book->user_id]);

        return $rules;
    }

    public function messages(): array
    {
        return parent::messages() + ['user_id.in' => '登録者IDは変更できません。'];
    }
}
