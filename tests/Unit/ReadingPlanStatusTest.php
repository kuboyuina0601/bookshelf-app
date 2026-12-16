<?php

namespace Tests\Unit;

use App\Enums\ReadingPlanStatus;
use PHPUnit\Framework\TestCase;

class ReadingPlanStatusTest extends TestCase
{
    public function test_statuses_have_japanese_labels_and_tailwind_classes(): void
    {
        $this->assertSame(['進行中', '読了', '期限切れ'], array_map(
            fn (ReadingPlanStatus $status): string => $status->label(),
            ReadingPlanStatus::cases()
        ));
        $this->assertSame('bg-blue-100 text-blue-800', ReadingPlanStatus::InProgress->badgeClass());
        $this->assertSame('bg-green-100 text-green-800', ReadingPlanStatus::Completed->badgeClass());
        $this->assertSame('bg-gray-100 text-gray-800', ReadingPlanStatus::Expired->badgeClass());
    }
}
