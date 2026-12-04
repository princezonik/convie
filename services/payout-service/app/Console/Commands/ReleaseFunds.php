<?php

namespace App\Console\Commands;

use App\Models\Release;
use App\Support\Postings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReleaseFunds extends Command
{
    protected $signature = 'payouts:release';

    protected $description = 'Move funds whose hold period has passed from pending to available';

    public function handle(Postings $postings): int
    {
        $due = Release::whereNull('released_at')->whereNotNull('release_at')->where('release_at', '<=', now())->get();

        foreach ($due as $release) {
            DB::transaction(fn () => $postings->release($release));
        }

        $this->info("Released {$due->count()} sub-orders.");

        return self::SUCCESS;
    }
}
