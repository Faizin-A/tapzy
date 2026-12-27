<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->decimal('price_monthly', 12, 2)->default(0)->after('price_amount');
            $table->decimal('price_yearly', 12, 2)->default(0)->after('price_monthly');
        });

        DB::table('subscription_plans')->where('billing_period', 'monthly')->update([
            'price_monthly' => DB::raw('price_amount'),
        ]);
        DB::table('subscription_plans')->where('billing_period', 'yearly')->update([
            'price_yearly' => DB::raw('price_amount'),
        ]);

        $this->deduplicateActivePendingPayments();

        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('active_pending_store_id')
                ->nullable()
                ->virtualAs("CASE WHEN `status` IN ('pending', 'submitted') THEN `store_id` ELSE NULL END");
            $table->unique('active_pending_store_id', 'uq_store_single_pending_payment');
        });
    }

    private function deduplicateActivePendingPayments(): void
    {
        $duplicateStoreIds = DB::table('subscription_payments')
            ->select('store_id')
            ->whereIn('status', ['pending', 'submitted'])
            ->groupBy('store_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('store_id');

        if ($duplicateStoreIds->isEmpty()) {
            return;
        }

        $hasAuditLogs = Schema::hasTable('audit_logs');
        $now = now();

        DB::transaction(function () use ($duplicateStoreIds, $hasAuditLogs, $now): void {
            foreach ($duplicateStoreIds as $storeId) {
                $candidates = DB::table('subscription_payments')
                    ->where('store_id', $storeId)
                    ->whereIn('status', ['pending', 'submitted'])
                    ->orderBy('id')
                    ->get()
                    ->all();

                if (count($candidates) <= 1) {
                    continue;
                }

                usort($candidates, function (object $a, object $b): int {
                    $rankA = $a->status === 'submitted' ? 0 : 1;
                    $rankB = $b->status === 'submitted' ? 0 : 1;

                    if ($rankA !== $rankB) {
                        return $rankA <=> $rankB;
                    }

                    if ($a->status === 'submitted') {
                        $submittedA = $a->submitted_at !== null ? Carbon::parse((string) $a->submitted_at) : null;
                        $submittedB = $b->submitted_at !== null ? Carbon::parse((string) $b->submitted_at) : null;

                        if ($submittedA === null && $submittedB !== null) {
                            return 1;
                        }
                        if ($submittedA !== null && $submittedB === null) {
                            return -1;
                        }
                        if ($submittedA !== null && $submittedB !== null && ! $submittedA->equalTo($submittedB)) {
                            return $submittedB <=> $submittedA;
                        }
                    }

                    return (int) $b->id <=> (int) $a->id;
                });

                $keep = $candidates[0];
                $losers = array_slice($candidates, 1);
                $reason = sprintf(
                    'Dibatalkan otomatis saat migrasi: hanya satu invoice aktif per toko (mempertahankan %s).',
                    $keep->invoice_number
                );

                foreach ($losers as $loser) {
                    DB::table('subscription_payments')
                        ->where('id', $loser->id)
                        ->whereIn('status', ['pending', 'submitted'])
                        ->update([
                            'status' => 'cancelled',
                            'rejection_reason' => $reason,
                            'updated_at' => $now,
                        ]);

                    if ($hasAuditLogs) {
                        DB::table('audit_logs')->insert([
                            'store_id' => $storeId,
                            'user_id' => null,
                            'action' => 'subscription.payment_deduplicated',
                            'entity_type' => 'App\\Models\\SubscriptionPayment',
                            'entity_id' => $loser->id,
                            'old_values' => json_encode([
                                'status' => $loser->status,
                                'invoice_number' => $loser->invoice_number,
                            ]),
                            'new_values' => json_encode([
                                'status' => 'cancelled',
                                'kept_payment_id' => (int) $keep->id,
                                'kept_invoice_number' => $keep->invoice_number,
                                'reason' => $reason,
                            ]),
                            'ip_address' => null,
                            'user_agent' => null,
                            'created_at' => $now,
                        ]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table): void {
            $table->dropUnique('uq_store_single_pending_payment');
            $table->dropColumn('active_pending_store_id');
        });

        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropColumn(['price_monthly', 'price_yearly']);
        });
    }
};
