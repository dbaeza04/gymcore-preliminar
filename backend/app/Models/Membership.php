<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
class Membership extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'membership_plan_id', 'status', 'starts_at', 'ends_at', 'frozen_at', 'cancelled_at'];
    protected function casts(): array {return ['starts_at'=>'date','ends_at'=>'date','frozen_at'=>'datetime','cancelled_at'=>'datetime'];}

    public function scopeCurrentlyActive(Builder $query): Builder
    {
        $today = today()->toDateString();

        return $query->where('status', 'active')->whereDate('starts_at', '<=', $today)->whereDate('ends_at', '>=', $today);
    }

    public function user(){return $this->belongsTo(User::class);}
    public function plan(){return $this->belongsTo(MembershipPlan::class,'membership_plan_id');}
}
