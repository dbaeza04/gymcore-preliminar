<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;

class CoachingAccess
{
    public static function members(User $coach): Builder
    {
        $members = User::where('role', 'client');

        return $coach->role === 'admin'
            ? $members
            : $members->whereIn('users.id', self::links('client_id', 'trainer_id', $coach->id));
    }

    public static function coaches(User $member): Builder
    {
        return User::where('role', 'trainer')->where('coach_approval_status', 'approved')
            ->whereIn('users.id', self::links('trainer_id', 'client_id', $member->id));
    }

    private static function links(string $select, string $condition, int $id): Query
    {
        return DB::table('routines')->select($select)->whereNotNull($select)->where($condition, $id)
            ->union(DB::table('nutrition_plans')->select($select)->where($condition, $id))
            ->union(DB::table('personal_sessions')->select($select)->where($condition, $id)->where('status', 'confirmed'));
    }
}
