<?php

namespace App\Services;

use App\Models\{Membership, MembershipPlan, User};
use Illuminate\Support\Facades\DB;

class MembershipService
{
    public function activate(User $user, MembershipPlan $plan, ?int $durationDays = null): Membership
    {
        return DB::transaction(function () use ($user, $plan, $durationDays) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            return $this->schedule($user, $plan, $user->renewalBase()->first(), $durationDays);
        });
    }

    public function activateAtReception(User $user, int $planId, ?int $expectedMembershipId): Membership
    {
        return DB::transaction(function () use ($user, $planId, $expectedMembershipId) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_unless($user->role === 'client', 422, 'Solo se pueden asignar membresías a socios.');

            $plan = MembershipPlan::whereKey($planId)->lockForUpdate()->first();
            abort_unless($plan?->is_active, 422, 'Selecciona un plan vigente.');

            $base = $user->renewalBase()->first();
            abort_if($base?->id !== $expectedMembershipId, 409, 'La membresía cambió. Revisa la vigencia antes de volver a confirmar.');

            return $this->schedule($user, $plan, $base);
        });
    }


    public function setStatus(User $user, Membership $membership, string $status): Membership
    {
        return DB::transaction(function () use ($user, $membership, $status) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $membership = $user->memberships()->whereKey($membership->id)->lockForUpdate()->firstOrFail();
            if ($membership->status === $status) {
                return $membership;
            }

            if ($status === 'frozen') {
                abort_unless($user->currentMembership()->first()?->id === $membership->id && !$user->frozenMembership()->exists(),
                    422, 'Solo puedes congelar una membresía vigente.');
                $membership->update(['status' => 'frozen', 'frozen_at' => now()]);

                return $membership;
            }

            abort_unless($membership->status === 'frozen' && $membership->frozen_at, 422, 'La membresía debe estar congelada.');
            $pausedDays = (int) $membership->frozen_at->copy()->startOfDay()->diffInDays(today());
            if ($pausedDays > 0) {
                $renewals = $user->memberships()->where('status', 'active')
                    ->whereDate('starts_at', '>', $membership->ends_at)->get();
                foreach ($renewals as $renewal) {
                    $renewal->update([
                        'starts_at' => $renewal->starts_at->addDays($pausedDays),
                        'ends_at' => $renewal->ends_at->addDays($pausedDays),
                    ]);
                }
            }
            $membership->update(['status' => 'active', 'frozen_at' => null, 'ends_at' => $membership->ends_at->addDays($pausedDays)]);

            return $membership;
        });
    }

    private function schedule(User $user, MembershipPlan $plan, ?Membership $base, ?int $durationDays = null): Membership
    {
        $startsAt = $base ? $base->ends_at->copy()->addDay() : today();

        return $user->memberships()->create([
            'membership_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addDays(($durationDays ?? $plan->duration_days) - 1),
        ])->setRelation('plan', $plan);
    }
}
