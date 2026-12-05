<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store_code' => $this->store_code,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'phone' => $this->phone,
            'address' => $this->address,
            'google_maps_url' => $this->google_maps_url,
            'avg_service_time' => $this->avg_service_time,
            'queue_prefix' => $this->queue_prefix,
            'ordering_mode' => $this->ordering_mode,
            'is_active' => $this->is_active,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'is_expired' => $this->isExpired(),
            'is_expiring_soon' => $this->isExpiringSoon(),
            'primary_merchant_activation_status' => $this->whenLoaded(
                'primaryMerchant',
                fn (): ?string => $this->primaryMerchant?->activation_status,
            ),
            'subscription' => $this->whenLoaded('currentSubscription', function (): ?array {
                $subscription = $this->currentSubscription;

                if ($subscription === null) {
                    return null;
                }

                return [
                    'id' => $subscription->id,
                    'status' => $subscription->status,
                    'plan' => $subscription->plan?->only(['id', 'code', 'name']),
                    'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
                    'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                    'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                    'cancelled_at' => $subscription->cancelled_at?->toIso8601String(),
                    'suspended_at' => $subscription->suspended_at?->toIso8601String(),
                    'is_operational' => $subscription->isActive() && $this->is_active && ! $this->trashed(),
                ];
            }),
            'has_primary_merchant' => $this->when(
                array_key_exists('has_primary_merchant', $this->resource->getAttributes()),
                (bool) $this->resource->getAttribute('has_primary_merchant'),
            ),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
