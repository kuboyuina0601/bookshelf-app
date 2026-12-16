<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * レビューの投稿と更新で共通のルールとメッセージ。
 */
abstract class ReviewRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'rating' => ['bail', 'required', 'integer', 'between:1,5'],
            'comment' => ['bail', 'required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'rating.required' => '評価を選択してください。',
            'rating.integer' => '評価は整数で指定してください。',
            'rating.between' => '評価は1から5の間で指定してください。',
            'comment.string' => 'コメントは文字列で入力してください。',
            'comment.required' => 'コメントは必須です。',
            'comment.max' => 'コメントは1000文字以内で入力してください。',
        ];
    }
}
