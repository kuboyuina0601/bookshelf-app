<?php

namespace App\Http\Requests;

class UpdateReadingPlanRequest extends StoreReadingPlanRequest
{
    /** 所有者の未完了計画だけ更新を許可する。 */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('readingPlan'));
    }

    /** 期日の検証規則を返す。 */
    public function rules(): array
    {
        return [
            'target_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01'],
        ];
    }
}
