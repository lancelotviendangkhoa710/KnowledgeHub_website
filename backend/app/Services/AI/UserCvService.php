<?php

namespace App\Services\AI;

use App\Models\User;
use App\Models\UserCv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class UserCvService
{
    public const STAGING_GRACE_MINUTES = 5;

    public function markAllPendingForUser(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $this->lockOwner($user);
            UserCv::query()->where('user_id', $user->id)->where('status', 'active')
                ->update(['status' => 'pending_delete', 'extracted_text' => null, 'assessment' => null, 'title' => null, 'summary' => null, 'updated_at' => now()]);
        });
    }

    public function deleteAllForUser(User $user): void
    {
        $this->markAllPendingForUser($user);
        $this->cleanupPendingForUser($user);
    }

    public function cleanupPendingForUser(User $user): void
    {
        $this->cleanupPending($user, true);
    }

    public function cleanupPending(User $user, bool $rejectActive = false, ?\DateTimeInterface $olderThan = null, ?array $ids = null): void
    {
        try {
            DB::transaction(function () use ($user, $rejectActive, $olderThan, $ids): void {
                $this->lockOwner($user, true);
                if ($rejectActive && UserCv::query()->where('user_id', $user->id)->where('status', 'active')->exists()) {
                    throw new RuntimeException('CV cleanup must be retried.');
                }
                $query = UserCv::query()->where('user_id', $user->id)->where('status', 'pending_delete');
                if ($olderThan !== null) {
                    $query->where('updated_at', '<=', $olderThan);
                }
                if ($ids !== null) {
                    $query->whereIn('id', $ids);
                }
                $rows = $query->lockForUpdate()->get();
                foreach ($rows as $row) {
                    $disk = Storage::disk('cv');
                    if (! $disk->delete($row->object_key) || $disk->exists($row->object_key)) {
                        throw new RuntimeException('CV cleanup failed.');
                    }
                    $row->delete();
                }
            });
        } catch (Throwable $exception) {
            throw new CvCleanupException($exception);
        }
    }

    private function lockOwner(User $user, bool $withDeleted = false): void
    {
        $query = User::query();
        if ($withDeleted) {
            $query->withTrashed();
        }
        $query->whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

}
