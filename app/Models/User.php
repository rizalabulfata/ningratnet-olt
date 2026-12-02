<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Jobs\SendTelegramNotificationJob;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Throwable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property UserRole $role
 * @property int|null $role_id
 * @property int|null $telegram_id
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'role', 'role_id', 'telegram_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'telegram_id' => 'integer',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin;
    }

    public function isOperator(): bool
    {
        return $this->role === UserRole::Operator;
    }

    public function isViewer(): bool
    {
        return $this->role === UserRole::Viewer;
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * @return BelongsTo<Role, $this>
     */
    public function roleModel(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->role_id !== null) {
            return $this->roleModel?->hasPermission($permission) ?? false;
        }

        return $this->isSuperAdmin();
    }

    public function sendPasswordResetNotification($token): void
    {
        $configured = (string) Setting::get('auth.password_reset_channels', 'both');
        $requested = request()?->input('channel');

        $effective = $configured !== 'both'
            ? $configured
            : (in_array($requested, ['email', 'telegram', 'both'], true) ? $requested : 'both');

        $url = url(route('password.reset', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ], false));

        $sentTelegram = false;

        if (in_array($effective, ['telegram', 'both'], true) && $this->telegram_id !== null) {
            $safeEmail = htmlspecialchars($this->email, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

            SendTelegramNotificationJob::dispatch(
                (int) $this->telegram_id,
                "🔐 <b>Password Reset Request</b>\n\nAccount: <code>{$safeEmail}</code>\nReset link:\n{$safeUrl}",
            );
            $sentTelegram = true;
        }

        if (in_array($effective, ['email', 'both'], true)) {
            try {
                $this->notify(new ResetPassword($token));
            } catch (Throwable $e) {
                if (! $sentTelegram) {
                    throw $e;
                }
            }
        }
    }
}
