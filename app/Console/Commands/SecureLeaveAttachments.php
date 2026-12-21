<?php

namespace App\Console\Commands;

use App\Models\LeaveRequest;
use App\Services\LeaveAttachmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class SecureLeaveAttachments extends Command
{
    protected $signature = 'leave:secure-attachments {--dry-run : list what would be moved}';
    protected $description = 'Move medical certificates / supporting documents from the public disk to the private disk';

    public function handle(): int
    {
        $moved = 0;
        $public  = Storage::disk(LeaveAttachmentService::LEGACY_DISK);
        $private = Storage::disk(LeaveAttachmentService::PRIVATE_DISK);

        LeaveRequest::withTrashed()->chunkById(200, function ($leaves) use (&$moved, $public, $private) {
            foreach ($leaves as $leave) {
                foreach (['medical_certificate', 'supporting_document'] as $column) {
                    $path = $leave->$column;
                    if (!$path || !$public->exists($path)) {
                        continue;
                    }
                    $this->line(($this->option('dry-run') ? '[dry] ' : '') . "#{$leave->id} {$path}");
                    if (!$this->option('dry-run')) {
                        $private->put($path, $public->get($path));
                        $public->delete($path);
                    }
                    $moved++;
                }
            }
        });

        $this->info("{$moved} file(s) " . ($this->option('dry-run') ? 'would be moved.' : 'moved to the private disk.'));

        return self::SUCCESS;
    }
}
