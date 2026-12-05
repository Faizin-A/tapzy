<?php

namespace Tests\Unit;

use App\Models\StoreSubscription;
use App\Services\Platform\ActivationCodeService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PlatformDomainTest extends TestCase
{
    public function test_activation_digest_is_hmac_and_not_plaintext(): void
    {
        config(['services.tapzy.activation_pepper' => 'test-pepper']);
        $plaintext = 'ABCDEFGH23456789JKLM';
        $digest = app(ActivationCodeService::class)->digest($plaintext);

        $this->assertSame(64, strlen($digest));
        $this->assertNotSame($plaintext, $digest);
        $this->assertSame($digest, app(ActivationCodeService::class)->digest($plaintext));
    }

    public function test_cancelled_subscription_remains_active_until_period_end(): void
    {
        $subscription = new StoreSubscription([
            'status' => 'cancelled',
            'current_period_end' => Carbon::now()->addDay(),
        ]);

        $this->assertTrue($subscription->isActive());
        $subscription->current_period_end = Carbon::now()->subSecond();
        $this->assertFalse($subscription->isActive());
    }
}
