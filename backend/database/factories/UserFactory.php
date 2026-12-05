<?php

namespace Database\Factories;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use LogicException;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    private ?string $roleState = null;

    private ?int $storeIdState = null;

    private bool $primaryState = false;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => Str::random(64),
            'remember_token' => Str::random(10),
            'activation_status' => 'active',
            'activated_at' => now(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (User $user): void {
            $validRoleAndStore = match ($user->role) {
                'super_admin' => $user->store_id === null,
                'merchant' => $user->store_id !== null,
                default => false,
            };

            if (! $validRoleAndStore) {
                throw new LogicException('Choose the superAdmin() or merchant(Store $store) factory state.');
            }
        });
    }

    public function newModel(array $attributes = []): User
    {
        $privilegedFields = [
            'role',
            'store_id',
            'is_primary',
            'activation_status',
            'activated_at',
            'activation_expires_at',
        ];
        $user = new User(array_diff_key($attributes, array_flip($privilegedFields)));
        $user->role = $this->roleState;
        $user->store_id = $this->storeIdState;
        $user->is_primary = $this->primaryState;

        if ($this->roleState !== null) {
            $user->activation_status = 'active';
            $user->activated_at = now();
        }

        return $user;
    }

    protected function newInstance(array $arguments = []): static
    {
        $factory = parent::newInstance($arguments);
        $factory->roleState = $this->roleState;
        $factory->storeIdState = $this->storeIdState;
        $factory->primaryState = $this->primaryState;

        return $factory;
    }

    public function superAdmin(): static
    {
        $factory = $this->newInstance();
        $factory->roleState = 'super_admin';
        $factory->storeIdState = null;

        return $factory;
    }

    public function merchant(Store $store): static
    {
        if (! $store->exists || $store->getKey() === null || $store->trashed()) {
            throw new LogicException('The merchant factory state requires a persisted, non-deleted store.');
        }

        $factory = $this->newInstance();
        $factory->roleState = 'merchant';
        $factory->storeIdState = (int) $store->getKey();

        return $factory;
    }

    public function primary(bool $primary = true): static
    {
        $factory = $this->newInstance();
        $factory->primaryState = $primary;

        return $factory;
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
