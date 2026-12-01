<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Model;
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    protected $guarded = [];
    protected $fillable = ['name', 'email', 'password', 'google_id', 'avatar_url', 'role', 'onboarding_completed', 'age', 'weight_kg', 'height_cm', 'primary_goal', 'previous_injuries', 'coach_invitation_code', 'coach_approval_status'];
    protected $hidden = ['password','remember_token'];
    protected function casts(): array { return ['email_verified_at'=>'datetime','disabled_at'=>'datetime','password'=>'hashed','onboarding_completed'=>'boolean','previous_injuries'=>'array','weight_kg'=>'decimal:2','height_cm'=>'decimal:2']; }
    public function memberships(){return $this->hasMany(Membership::class);}

    public function currentMembership()
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['ends_at' => 'max', 'id' => 'max'],
            fn ($query) => $query->currentlyActive(),
        );
    }

    public function renewalBase()
    {
        return $this->hasOne(Membership::class)->ofMany(
            ['ends_at' => 'max', 'id' => 'max'],
            fn ($query) => $query->where(fn ($term) => $term->where('status', 'frozen')
                ->orWhere(fn ($active) => $active->where('status', 'active')->whereDate('ends_at', '>=', today()))),
        );
    }

    public function frozenMembership()
    {
        return $this->hasOne(Membership::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', 'frozen'));
    }

    public function trainerProfile(){return $this->hasOne(TrainerProfile::class);}
    public function routines(){return $this->hasMany(Routine::class,'client_id');}
    public function checkins(){return $this->hasMany(PreWorkoutCheckin::class);}
    public function accessLogs(){return $this->hasMany(GymAccessLog::class);}
    public function workoutLogs(){return $this->hasMany(WorkoutLog::class);}
    public function isCoachApproved(): bool { return $this->role === 'trainer' && $this->coach_approval_status === 'approved';}
}
