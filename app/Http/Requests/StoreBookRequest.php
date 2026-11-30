<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['bail', 'required', 'string', 'max:255'],
            'author' => ['bail', 'required', 'string', 'max:255'],
            'isbn' => ['bail', 'required', 'string', 'digits:13', 'unique:books,isbn'],
            'published_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
            'description' => ['bail', 'nullable', 'string', 'max:2000'],
            'image_url' => ['bail', 'nullable', 'string', 'url:http,https', 'max:2048'],
            'genres' => ['bail', 'required', 'array'],
            'genres.*' => ['bail', 'integer', 'distinct', 'exists:genres,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'タイトルは必須です。',
            'title.string' => 'タイトルは文字列で入力してください。',
            'title.max' => 'タイトルは255文字以内で入力してください。',
            'author.required' => '著者は必須です。',
            'author.string' => '著者は文字列で入力してください。',
            'author.max' => '著者は255文字以内で入力してください。',
            'isbn.required' => 'ISBNは必須です。',
            'isbn.string' => 'ISBNは文字列で入力してください。',
            'isbn.digits' => 'ISBNは13桁の数字で入力してください。',
            'isbn.unique' => 'このISBNはすでに登録されています。',
            'published_date.required' => '出版日は必須です。',
            'published_date.date_format' => '出版日は「2024-01-31」の形式で、実在する日付を入力してください。',
            'published_date.after_or_equal' => '出版日は1000年1月1日以降の日付を入力してください。',
            'description.string' => '説明は文字列で入力してください。',
            'description.max' => '説明は2000文字以内で入力してください。',
            'image_url.string' => '画像URLは文字列で入力してください。',
            'image_url.url' => '画像URLは「http://」か「https://」で始まる正しい形式で入力してください。',
            'image_url.max' => '画像URLは2048文字以内で入力してください。',
            'genres.required' => 'ジャンルを1つ以上選択してください。',
            'genres.array' => 'ジャンルの指定が正しくありません。',
            'genres.*.integer' => 'ジャンルの指定が正しくありません。',
            'genres.*.distinct' => '同じジャンルが重複して指定されています。',
            'genres.*.exists' => '選択されたジャンルは存在しません。',
        ];
    }
}
