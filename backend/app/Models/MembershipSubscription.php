<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MembershipSubscription extends Model
{
    protected $fillable = [
        'user_id', 'membership_plan_id', 'reference', 'provider_id', 'status',
        'amount', 'duration_days', 'checkout_url',
    ];

    protected $hidden = ['reference', 'provider_id'];
    protected $casts = ['amount' => 'decimal:2', 'duration_days' => 'integer'];
}
