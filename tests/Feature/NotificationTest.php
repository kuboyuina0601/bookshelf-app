<?php

namespace Tests\Feature;

use App\Enums\ReminderTiming;
use App\Models\Book;
use App\Models\ReadingPlan;
use App\Models\User;
use App\Notifications\ReadingPlanReminder;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    /** テスト間で固定した日時を解除する。 */
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 一覧と既読操作は未認証ユーザーをログイン画面へ転送する。 */
    public function test_guest_is_redirected_for_index_and_read(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $notification = $user->notifications()->firstOrFail();

        $this->get(route('notifications.index'))->assertRedirect('/login');
        $this->post(route('notifications.read', $notification->id))->assertRedirect('/login');
    }

    /** 通知がない場合は空状態を表示する。 */
    public function test_empty_state_is_displayed(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません。');
    }

    /** 一覧は本人分だけを新しい順で表示し、通知内容と未読数を表示する。 */
    public function test_index_lists_owned_notifications_in_newest_order_and_shows_unread_count(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $plan = ReadingPlan::factory()->create([
            'book_id' => Book::factory()->create(['title' => '通知対象の本'])->id,
            'target_date' => '2026-12-17',
        ]);
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $first = $user->notifications()->firstOrFail();
        Carbon::setTestNow('2026-12-17 12:00:01');
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::ThreeDaysBefore->value));
        $second = $user->notifications()->whereKeyNot($first->id)->firstOrFail();
        $other->notify(new ReadingPlanReminder($plan, ReminderTiming::ThreeDaysAfter->value));

        $response = $this->actingAs($user)->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('今日は読書計画の期日です')
            ->assertSee('『通知対象の本』の読書期日は今日（12月17日）です。')
            ->assertSee('読書計画の期日が近づいています')
            ->assertDontSee('読書計画の期日を過ぎています');

        $this->assertSame([$second->id, $first->id], $response->viewData('notifications')->pluck('id')->all());
        $response->assertSee('2');
    }

    /** 同じ日時の通知はIDの降順で表示する。 */
    public function test_notifications_with_the_same_timestamp_use_id_descending_order(): void
    {
        Carbon::setTestNow('2026-12-17 12:00:00');
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $first = $user->notifications()->firstOrFail();
        DB::table('notifications')->where('id', $first->id)->update(['id' => '00000000-0000-0000-0000-000000000001']);
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::ThreeDaysBefore->value));
        $second = $user->notifications()->where('id', '!=', '00000000-0000-0000-0000-000000000001')->firstOrFail();
        DB::table('notifications')->where('id', $second->id)->update(['id' => '00000000-0000-0000-0000-000000000002']);

        $response = $this->actingAs($user)->get(route('notifications.index'))->assertOk();
        $this->assertSame(['00000000-0000-0000-0000-000000000002', '00000000-0000-0000-0000-000000000001'], $response->viewData('notifications')->pluck('id')->all());
    }

    /** 本人の通知を既読にして成功メッセージとともに一覧へ戻す。 */
    public function test_read_marks_notification_as_read_and_redirects_with_message(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $notification = $user->notifications()->firstOrFail();

        $this->actingAs($user)->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', '通知を既読にしました。');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /** 他人の通知を指定しても404となり通知は未読のままにする。 */
    public function test_read_of_another_users_notification_returns_not_found_unchanged(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $owner->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $notification = $owner->notifications()->firstOrFail();

        $this->actingAs($other)->post(route('notifications.read', $notification->id))->assertNotFound();
        $this->assertNull($notification->fresh()->read_at);
    }

    /** 存在しない通知を指定すると404になる。 */
    public function test_read_of_unknown_notification_returns_not_found(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('notifications.read', '00000000-0000-0000-0000-000000000000'))
            ->assertNotFound();
    }

    /** 既読通知を再度指定しても成功する。 */
    public function test_already_read_notification_can_be_read_again(): void
    {
        $user = User::factory()->create();
        $plan = ReadingPlan::factory()->create();
        $user->notify(new ReadingPlanReminder($plan, ReminderTiming::OnDueDate->value));
        $notification = $user->notifications()->firstOrFail();
        $notification->markAsRead();

        $this->actingAs($user)->post(route('notifications.read', $notification->id))
            ->assertRedirect(route('notifications.index'))
            ->assertSessionHas('success', '通知を既読にしました。');
    }
}
