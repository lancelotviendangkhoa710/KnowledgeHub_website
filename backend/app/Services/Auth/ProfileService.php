<?php

namespace App\Services\Auth;

use App\Models\PersonalAccessToken;
use App\Models\User;
use App\Models\UserCv;
use App\Services\AI\CvCleanupException;
use App\Services\AI\UserCvService;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Password;
use Illuminate\Hashing\HashManager;
use Illuminate\Validation\ValidationException;

class ProfileService
{
    public function __construct(
        private HashManager $hash,
        private DatabaseManager $database,
        private UserCvService $userCvs,
    ) {}

    public function update(User $user, array $attributes): User
    {
        $user->update(['name' => $attributes['name']]);

        return $user->load('roles');
    }

    /**
     * Change the password after re-verifying the current one, then revoke every
     * other session so a stolen token cannot outlive the credential change.
     */
    public function changePassword(User $user, string $currentPassword, string $newPassword): void
    {
        $this->database->transaction(function () use ($user, $currentPassword, $newPassword): void {
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->assertPassword($locked, $currentPassword);

            $user->forceFill(['password' => $newPassword, 'has_password' => true])->save();
            // A reset link mailed earlier must not be able to undo this change.
            Password::broker()->deleteToken($locked);

            $current = $user->currentAccessToken();
            $user->tokens()
                ->when($current instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $current->getKey()))
                ->delete();
        });
    }

    /**
     * Soft-delete the account only after its saved CV has been removed.
     * Other domains retain their independent retention requirements.
     */
    public function deleteAccount(User $user, string $currentPassword): void
    {
        $this->database->transaction(function () use ($user, $currentPassword): void {
            // Same lock order as changeStatus: admin role row first, then the user row.
            $this->database->table('roles')->where('name', 'admin')->lockForUpdate()->value('id');
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->assertPassword($locked, $currentPassword);

            // The last admin cannot leave the platform without an administrator.
            if ($user->roles()->where('name', 'admin')->exists() && $this->otherActiveAdmins($user) === 0) {
                throw ValidationException::withMessages([
                    'current_password' => ['The last administrator cannot delete their account.'],
                ]);
            }
        });

        // Commit the tombstone before touching Storage so a failed deletion
        // remains excluded from retrieval and can be retried.
        $this->userCvs->markAllPendingForUser($user);
        // Storage I/O takes place without the global admin-role lock. A final
        // transaction rechecks both the admin invariant and absence of CV rows.
        $this->userCvs->cleanupPendingForUser($user);

        $this->database->transaction(function () use ($user, $currentPassword): void {
            $this->database->table('roles')->where('name', 'admin')->lockForUpdate()->value('id');
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $this->assertPassword($locked, $currentPassword);

            if ($locked->roles()->where('name', 'admin')->exists() && $this->otherActiveAdmins($locked) === 0) {
                throw ValidationException::withMessages([
                    'current_password' => ['The last administrator cannot delete their account.'],
                ]);
            }

            // A concurrent upload after cleanup must make deletion fail. The
            // owner lock serializes this check with CV writes and soft-delete.
            if (UserCv::query()->where('user_id', $locked->getKey())->exists()) {
                throw new CvCleanupException;
            }

            $locked->tokens()->delete();
            $locked->delete();
        });
    }

    private function otherActiveAdmins(User $user): int
    {
        return User::query()
            ->where('status', 'active')
            ->whereKeyNot($user->getKey())
            ->whereHas('roles', fn ($q) => $q->where('name', 'admin'))
            ->count();
    }

    public function assertPassword(User $user, string $password): void
    {
        if (! $this->hash->check($password, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The provided password is incorrect.'],
            ]);
        }
    }
}
