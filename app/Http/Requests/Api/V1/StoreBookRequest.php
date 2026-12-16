<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\StoreBookRequest as BaseStoreBookRequest;

/**
 * 公開APIの書籍登録。入力項目と検証は画面の書籍登録と同じ。
 * 登録者はトークンのユーザーにするため、user_id は受け取らない。
 */
class StoreBookRequest extends BaseStoreBookRequest {}
