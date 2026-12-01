<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as BaseStoreBookRequest;

class StoreBookRequest extends BaseStoreBookRequest
{
    public function rules(): array
    {
        return parent::rules() + ['user_id' => ['bail', 'required', 'integer', 'exists:users,id']];
    }

    public function messages(): array
    {
        return parent::messages() + [
            'user_id.required' => '登録者IDは必須です。',
            'user_id.integer' => '登録者IDは整数で指定してください。',
            'user_id.exists' => '指定された登録者は存在しません。',
        ];
    }
}
