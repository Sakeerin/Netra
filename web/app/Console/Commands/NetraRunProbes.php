<?php

namespace App\Console\Commands;

use App\Services\ProbeRunnerService;
use Illuminate\Console\Command;

class NetraRunProbes extends Command
{
    protected $signature = 'netra:run-probes';

    protected $description = 'Execute all active Application, Hardware Sensor, Proxmox, and SSL Certificate probes';

    public function handle(ProbeRunnerService $runner): int
    {
        $summary = $runner->runAllActiveProbes();
        $this->info(sprintf(
            'Checked %d probes -> up: %d, warning: %d, critical: %d',
            $summary['checked'],
            $summary['up'],
            $summary['warning'],
            $summary['critical']
        ));

        return self::SUCCESS;
    }
}
