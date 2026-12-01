<?php

namespace App\Listeners;

use App\Models\Tprm\PortalUser;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Auth\Authenticatable;

class LogAuthActivity
{
    public function handleLogin(Login $event): void
    {
        ActivityLogger::log(
            event: 'login',
            subject: $this->account($event->user),
            description: 'User signed in',
            userId: $this->internalId($event->user),
            userName: $this->account($event->user)?->name,
            userEmail: $this->account($event->user)?->email,
            organizationId: $this->account($event->user)?->organization_id,
        );
    }

    public function handleLogout(Logout $event): void
    {
        if (! $event->user) {
            return;
        }

        ActivityLogger::log(
            event: 'logout',
            subject: $this->account($event->user),
            description: 'User signed out',
            userId: $this->internalId($event->user),
            userName: $this->account($event->user)?->name,
            userEmail: $this->account($event->user)?->email,
            organizationId: $this->account($event->user)?->organization_id,
        );
    }

    public function handleFailed(Failed $event): void
    {
        $email = $event->credentials['email'] ?? null;

        ActivityLogger::log(
            event: 'login_failed',
            subject: null,
            description: 'Login attempt failed'.($email ? " for {$email}" : ''),
            properties: [
                'email' => $email,
            ],
            userId: $this->internalId($event->user),
            userEmail: $email,
            organizationId: $this->account($event->user)?->organization_id,
        );
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        ActivityLogger::log(
            event: 'password_reset',
            subject: $this->account($event->user),
            description: 'Password reset completed',
            userId: $this->internalId($event->user),
            userName: $this->account($event->user)?->name,
            userEmail: $this->account($event->user)?->email,
            organizationId: $this->account($event->user)?->organization_id,
        );
    }

    /**
     * The account behind an auth event: an internal user, or a vendor on the
     * `tprm-portal` guard. Any other Authenticatable is logged with no subject or
     * profile fields rather than read for properties the interface does not promise.
     */
    private function account(?Authenticatable $user): User|PortalUser|null
    {
        return $user instanceof User || $user instanceof PortalUser ? $user : null;
    }

    /**
     * `activity_logs.user_id` is a key into `users`. A vendor's id belongs to another
     * table, where the same number is somebody on our staff.
     */
    private function internalId(?Authenticatable $user): ?int
    {
        return $user instanceof User ? (int) $user->getKey() : null;
    }
}
