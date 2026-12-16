<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReadingPlanRequest extends FormRequest
{
    /** リクエストを許可する。 */
    public function authorize(): bool
    {
        return true;
    }

    /** 登録項目の検証規則を返す。 */
    public function rules(): array
    {
        return [
            'book_id' => ['bail', 'required', 'integer', 'exists:books,id'],
            'target_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
        ];
    }

    /** 登録時の日本語エラーメッセージを返す。 */
    public function messages(): array
    {
        return [
            'book_id.required' => '書籍を選択してください。',
            'book_id.integer' => '選択された書籍は存在しません。',
            'book_id.exists' => '選択された書籍は存在しません。',
            'target_date.required' => '期日を入力してください。',
            'target_date.date_format' => '期日は「2024-01-31」の形式で、実在する日付を入力してください。',
            'target_date.after_or_equal' => '期日は1000年1月1日以降の日付を入力してください。',
        ];
    }
}
