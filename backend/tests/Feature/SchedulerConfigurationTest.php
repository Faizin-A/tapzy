<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

class SchedulerConfigurationTest extends TestCase
{
    public function test_operational_schedules_are_daily_and_guarded_against_duplicate_runs(): void
    {
        $events = collect(app(Schedule::class)->events());

        $subscriptionExpirations = $events->first(
            fn ($event): bool => str_contains($event->command, 'subscription:process-expirations'),
        );
        $ttsPruning = $events->first(
            fn ($event): bool => str_contains($event->command, 'tts:prune-cache'),
        );

        $this->assertNotNull($subscriptionExpirations);
        $this->assertSame('15 0 * * *', $subscriptionExpirations->expression);
        $this->assertTrue($subscriptionExpirations->withoutOverlapping);
        $this->assertTrue($subscriptionExpirations->onOneServer);

        $this->assertNotNull($ttsPruning);
        $this->assertSame('0 2 * * *', $ttsPruning->expression);
        $this->assertTrue($ttsPruning->withoutOverlapping);
        $this->assertTrue($ttsPruning->onOneServer);
    }
}
