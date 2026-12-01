<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Membership, User};
use App\Services\MembershipService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MemberStatusController extends Controller
{
    public function setAccount(Request $request, User $user)
    {
        $active = (bool) $request->validate(['active' => 'required|boolean'])['active'];
        abort_if(!$active && $request->user()->id === $user->id, 422, 'No puedes desactivar la cuenta con la que estás operando.');

        $updated = DB::transaction(function () use ($user, $active) {
            $updated = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $updated->forceFill(['disabled_at' => $active ? null : ($updated->disabled_at ?? now())])->save();
            if (!$active) {
                $updated->tokens()->delete();
            }

            return $updated;
        });

        return response()->json(['user' => $updated]);
    }

    public function setMembership(Request $request, User $user, Membership $membership, MembershipService $service)
    {
        abort_unless($membership->user_id === $user->id, 404);
        $status = $request->validate(['status' => 'required|in:active,frozen'])['status'];

        return response()->json(['membership' => $service->setStatus($user, $membership, $status)]);
    }
}
