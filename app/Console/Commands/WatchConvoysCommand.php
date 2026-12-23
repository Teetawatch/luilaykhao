<?php

namespace App\Console\Commands;

use App\Services\ConvoyBoardService;
use Illuminate\Console\Command;

class WatchConvoysCommand extends Command
{
    protected $signature = 'convoy:watch';

    protected $description = 'Record convoy regroup-stop arrivals from GPS and post "every van has left" into the convoy staff room (no Google calls).';

    public function handle(ConvoyBoardService $board): int
    {
        $checked = $board->watch();

        if ($checked > 0) {
            $this->info("Convoys checked: {$checked}");
        }

        return self::SUCCESS;
    }
}
