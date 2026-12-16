<?php

namespace Tests\Unit;

use App\Enums\ReminderTiming;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\Carbon;
use Tests\TestCase;

class ReadingPlanReminderTest extends TestCase
{
    /** テスト間で固定した日時を解除する。 */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 各タイミングの通知データを所定の日本語で生成する。 */
    public function test_data_is_generated_for_each_timing(): void
    {
        Carbon::setTestNow('2026-12-14 09:00:00');
        $book = new Book(['title' => '星の王子さま']);
        $plan = new ReadingPlan(['target_date' => '2026-12-17']);
        $plan->setRelation('book', $book);
        $plan->setAttribute('id', 42);
        $plan->setAttribute('book_id', 7);
        $user = new User;

        $cases = [
            ReminderTiming::ThreeDaysBefore->value => ['読書計画の期日が近づいています', '『星の王子さま』の読書期日（12月17日）まで3日です。'],
            ReminderTiming::OnDueDate->value => ['今日は読書計画の期日です', '『星の王子さま』の読書期日は今日（12月17日）です。'],
            ReminderTiming::ThreeDaysAfter->value => ['読書計画の期日を過ぎています', '『星の王子さま』の読書期日（12月17日）から3日が過ぎました。計画を見直しましょう。'],
        ];

        foreach ($cases as $timing => [$title, $body]) {
            $notification = new ReadingPlanReminder($plan, $timing);
            $data = $notification->toDatabase($user);
            $this->assertSame([
                'reading_plan_id' => 42,
                'book_id' => 7,
                'book_title' => '星の王子さま',
                'target_date' => '2026-12-17',
                'timing' => $timing,
                'title' => $title,
                'body' => $body,
            ], $data);
            $this->assertSame($data, $notification->toArray($user));
            $this->assertSame(['database'], $notification->via($user));
        }
    }
}
