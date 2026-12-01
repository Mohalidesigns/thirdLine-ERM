<?php

namespace App\Listeners;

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
            subject: $this->asUser($event->user),
            description: 'User signed in',
            userId: $event->user->getAuthIdentifier(),
            userName: $this->asUser($event->user)?->name,
            userEmail: $this->asUser($event->user)?->email,
            organizationId: $this->asUser($event->user)?->organization_id,
        );
    }

    public function handleLogout(Logout $event): void
    {
        if (! $event->user) {
            return;
        }

        ActivityLogger::log(
            event: 'logout',
            subject: $this->asUser($event->user),
            description: 'User signed out',
            userId: $event->user->getAuthIdentifier(),
            userName: $this->asUser($event->user)?->name,
            userEmail: $this->asUser($event->user)?->email,
            organizationId: $this->asUser($event->user)?->organization_id,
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
            userId: $event->user?->getAuthIdentifier(),
            userEmail: $email,
            organizationId: $this->asUser($event->user)?->organization_id,
        );
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        ActivityLogger::log(
            event: 'password_reset',
            subject: $this->asUser($event->user),
            description: 'Password reset completed',
            userId: $event->user->getAuthIdentifier(),
            userName: $this->asUser($event->user)?->name,
            userEmail: $this->asUser($event->user)?->email,
            organizationId: $this->asUser($event->user)?->organization_id,
        );
    }

    /**
     * Auth events carry an Authenticatable. Every one this application issues is a
     * User; anything else (a custom guard) is logged with no subject or profile
     * fields rather than read for properties the interface does not promise.
     */
    private function asUser(?Authenticatable $user): ?User
    {
        return $user instanceof User ? $user : null;
    }
}
