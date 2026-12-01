<?php

use App\Models\Membership;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $links = [];
        DB::table('payments')->where('status', 'paid')->whereNull('payable_id')
            ->whereNotNull('paid_at')->chunkById(250, function ($payments) use (&$links) {
                foreach ($payments as $payment) {
                    $metadata = json_decode($payment->webhook_metadata ?? '{}', true);
                    $planId = $metadata['payload']['membership_plan_id'] ?? null;
                    if (($metadata['kind'] ?? null) !== 'membership' || !$planId) {
                        continue;
                    }

                    $terms = DB::table('memberships')->where('user_id', $payment->user_id)
                        ->where('membership_plan_id', $planId)->where('created_at', $payment->paid_at)
                        ->limit(2)->pluck('id');

                    if ($terms->count() === 1) {
                        $links[$terms->first()][] = $payment->id;
                    }
                }
            });

        foreach ($links as $termId => $paymentIds) {
            if (count($paymentIds) === 1 && !DB::table('payments')->where('payable_type', Membership::class)
                ->where('payable_id', $termId)->exists()) {
                DB::table('payments')->where('id', $paymentIds[0])
                    ->update(['payable_type' => Membership::class, 'payable_id' => $termId]);
            }
        }
    }

    public function down(): void
    {
        // Confirmed links remain useful when reverting a deployment.
    }
};
