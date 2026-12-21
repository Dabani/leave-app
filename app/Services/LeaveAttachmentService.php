<?php

namespace App\Services;

use App\Models\LeaveRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Leave attachments (medical certificates, study documents) are personal data.
 * New files are stored on the PRIVATE disk and are only served through
 * LeaveAttachmentController after a policy check. Files uploaded by older
 * versions live on the public disk; they are still readable here, and
 * `php artisan leave:secure-attachments` moves them to the private disk.
 */
class LeaveAttachmentService
{
    public const PRIVATE_DISK = 'local';
    public const LEGACY_DISK  = 'public';

    public const TYPES = [
        'medical'    => ['column' => 'medical_certificate', 'dir' => 'leave_attachments/medical', 'label' => 'Medical certificate'],
        'supporting' => ['column' => 'supporting_document',  'dir' => 'leave_attachments/supporting', 'label' => 'Supporting document'],
    ];

    public function store(UploadedFile $file, string $type): string
    {
        return $file->store(self::TYPES[$type]['dir'], self::PRIVATE_DISK);
    }

    /** Disk holding the file, or null when the file is missing. */
    public function diskFor(?string $path): ?string
    {
        if (!$path) {
            return null;
        }

        foreach ([self::PRIVATE_DISK, self::LEGACY_DISK] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return $disk;
            }
        }

        return null;
    }

    public function delete(?string $path): void
    {
        if ($disk = $this->diskFor($path)) {
            Storage::disk($disk)->delete($path);
        }
    }

    public function pathFor(LeaveRequest $leave, string $type): ?string
    {
        return $leave->{self::TYPES[$type]['column']};
    }
}
