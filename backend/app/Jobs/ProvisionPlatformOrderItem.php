<?php

namespace App\Jobs;

use App\Models\PlatformOrderItem;
use App\Services\Platform\ProvisioningService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProvisionPlatformOrderItem implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $backoff = 10;

    public function __construct(public readonly int $itemId) {}

    public function handle(ProvisioningService $service): void
    {
        $service->provision(PlatformOrderItem::query()->findOrFail($this->itemId));
    }
}
