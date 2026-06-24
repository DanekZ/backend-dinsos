<?php

namespace App\Jobs;

use App\Models\ImportBatch;
use App\Services\Import\ImportCommitter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CommitImportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public ImportBatch $batch)
    {
    }

    public function handle(ImportCommitter $committer): void
    {
        $committer->commit($this->batch);
    }
}
