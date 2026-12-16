<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Book;
use Illuminate\Validation\Rule;

/**
 * 公開APIの書籍更新。所有者でなければ、入力チェックより先に403を返す。
 */
class UpdateBookRequest extends StoreBookRequest
{
    public function authorize(): bool
    {
        $book = $this->route('book');

        return $book instanceof Book && $this->user()?->can('update', $book) === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['isbn'] = ['bail', 'nullable', 'string', 'digits:13', Rule::unique('books', 'isbn')->ignore($this->route('book'))];

        return $rules;
    }
}
