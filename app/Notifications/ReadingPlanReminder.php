<?php

namespace App\Notifications;

use App\Enums\ReminderTiming;
use App\Models\ReadingPlan;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use InvalidArgumentException;

class ReadingPlanReminder extends Notification
{
    use Queueable;

    public function __construct(
        private readonly ReadingPlan $plan,
        private readonly string $timing,
    ) {
        if (! in_array($timing, ReminderTiming::values(), true)) {
            throw new InvalidArgumentException('通知の種類が正しくありません。');
        }
    }

    /** 通知に使用する配信先を返す。 */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** データベース通知に保存する内容を返す。 */
    public function toDatabase(object $notifiable): array
    {
        $bookTitle = $this->plan->book->title;
        $targetDate = $this->plan->target_date;
        $formattedDate = $targetDate->format('n月j日');

        [$title, $body] = match ($this->timing) {
            ReminderTiming::ThreeDaysBefore->value => [
                '読書計画の期日が近づいています',
                "『{$bookTitle}』の読書期日（{$formattedDate}）まで3日です。",
            ],
            ReminderTiming::OnDueDate->value => [
                '今日は読書計画の期日です',
                "『{$bookTitle}』の読書期日は今日（{$formattedDate}）です。",
            ],
            ReminderTiming::ThreeDaysAfter->value => [
                '読書計画の期日を過ぎています',
                "『{$bookTitle}』の読書期日（{$formattedDate}）から3日が過ぎました。計画を見直しましょう。",
            ],
        };

        return [
            'reading_plan_id' => $this->plan->id,
            'book_id' => $this->plan->book_id,
            'book_title' => $bookTitle,
            'target_date' => $targetDate->format('Y-m-d'),
            'timing' => $this->timing,
            'title' => $title,
            'body' => $body,
        ];
    }

    /** データベース通知の内容を返す。 */
    public function toArray(object $notifiable): array
    {
        return $this->toDatabase($notifiable);
    }
}
