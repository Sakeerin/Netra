<?php

namespace App\Console\Commands;

use App\Services\WeeklyHealthReportService;
use Illuminate\Console\Command;

class NetraSendWeeklyReport extends Command
{
    protected $signature = 'netra:send-weekly-report';

    protected $description = 'Generate and push the Weekly Network Health Summary Flex Message to active LINE channels';

    public function handle(WeeklyHealthReportService $reportService): int
    {
        $result = $reportService->sendSummaryToLineChannels();
        $this->info($result['message']);

        return self::SUCCESS;
    }
}
