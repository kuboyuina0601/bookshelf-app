<?php

namespace App\Console\Commands;

use App\Services\ReadingPlanBatchService;
use Illuminate\Console\Command;

class ProcessReadingPlans extends Command
{
    protected $signature = 'reading-plans:process';

    protected $description = '期限切れの読書計画を失効させ、リマインダー通知を送信する';

    /** 読書計画の日次処理を実行する。 */
    public function handle(ReadingPlanBatchService $service): int
    {
        $counts = $service->process();
        $this->info("期限切れにした計画: {$counts['expired']}件");
        $this->info("送信した通知: {$counts['notifications']}件");

        return self::SUCCESS;
    }
}
