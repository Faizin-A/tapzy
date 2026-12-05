<?php

namespace App\Models;

use App\Models\Builders\UserBuilder;
use App\Services\Auth\UserSessionRevocationService;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'username', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'session_generation'])]
#[UseEloquentBuilder(UserBuilder::class)]
class User extends Authenticatable
{
    private bool $sessionLifecycleMutationAllowed = false;

    private bool $modelUpdateInProgress = false;

    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes {
        SoftDeletes::restore as private restoreWithoutSessionRevocation;
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (! Schema::hasColumn($user->getTable(), 'username')) {
                return;
            }
            if (is_string($user->username) && trim($user->username) !== '') {
                return;
            }
            $base = Str::slug(Str::before((string) $user->email, '@'), '_');
            $base = substr($base !== '' ? $base : 'user', 0, 40);
            $candidate = $base;
            $suffix = 1;
            while (static::withTrashed()->where('username', $candidate)->exists()) {
                $candidate = substr($base, 0, 40).(++$suffix);
            }
            $user->username = $candidate;
        });

        static::saving(function (User $user): void {
            $validStoreRole = match ($user->role) {
                'super_admin' => $user->store_id === null,
                'merchant' => $user->store_id !== null,
                default => false,
            };

            if (! $validStoreRole) {
                throw ValidationException::withMessages([
                    'role' => 'Super admin harus tanpa toko; merchant wajib terhubung ke toko.',
                    'store_id' => 'Kombinasi peran dan toko pengguna tidak valid.',
                ]);
            }
        });
    }

    public function delete(): ?bool
    {
        return app(UserSessionRevocationService::class)->softDelete(
            $this,
            fn (User $user): ?bool => $user->performSoftDelete(),
        );
    }

    public function restore(): bool
    {
        return app(UserSessionRevocationService::class)->restore(
            $this,
            fn (User $user): bool => $user->performRestore(),
        );
    }

    public function forceDelete(): ?bool
    {
        return app(UserSessionRevocationService::class)->permanentlyDelete(
            $this,
            fn (User $user): ?bool => $user->performForceDelete(),
        );
    }

    public function allowsSessionLifecycleMutation(): bool
    {
        return $this->sessionLifecycleMutationAllowed;
    }

    public function allowsExplicitModelUpdate(): bool
    {
        return $this->modelUpdateInProgress;
    }

    protected function performUpdate(Builder $query)
    {
        $this->modelUpdateInProgress = true;

        try {
            return parent::performUpdate($query);
        } finally {
            $this->modelUpdateInProgress = false;
        }
    }

    private function performSoftDelete(): ?bool
    {
        $this->sessionLifecycleMutationAllowed = true;

        try {
            return parent::delete();
        } finally {
            $this->sessionLifecycleMutationAllowed = false;
        }
    }

    private function performRestore(): bool
    {
        $this->sessionLifecycleMutationAllowed = true;

        try {
            return $this->restoreWithoutSessionRevocation();
        } finally {
            $this->sessionLifecycleMutationAllowed = false;
        }
    }

    private function performForceDelete(): ?bool
    {
        $this->sessionLifecycleMutationAllowed = true;
        try {
            $deleted = $this->getConnection()->table($this->getTable())
                ->where($this->getKeyName(), $this->getKey())
                ->delete();

            if ($deleted < 1) {
                return false;
            }

            $this->exists = false;
            $this->wasRecentlyCreated = false;

            return true;
        } finally {
            $this->sessionLifecycleMutationAllowed = false;
        }
    }

    /**
     * Get the store assigned to the user.
     *
     * @return BelongsTo<Store, $this>
     */
    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * Get queue status history entries changed by the user.
     *
     * @return HasMany<QueueStatusHistory, $this>
     */
    public function queueStatusHistories(): HasMany
    {
        return $this->hasMany(QueueStatusHistory::class, 'changed_by_user_id');
    }

    /**
     * Get audit log entries created by the user.
     *
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    public function receivedNotifications(): HasMany
    {
        return $this->hasMany(MerchantNotification::class, 'recipient_user_id');
    }

    public function sentNotifications(): HasMany
    {
        return $this->hasMany(MerchantNotification::class, 'sender_user_id');
    }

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
            'session_generation' => 'integer',
            'is_primary' => 'boolean',
            'activated_at' => 'datetime',
            'activation_expires_at' => 'datetime',
        ];
    }

    public function isPendingActivation(): bool
    {
        return $this->role === 'merchant' && $this->activation_status === 'pending_activation';
    }

    public function canAuthenticate(): bool
    {
        return ! $this->trashed() && $this->activation_status === 'active';
    }
}
