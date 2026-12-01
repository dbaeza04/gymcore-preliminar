<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class TrainerProfile extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'bio', 'specialties', 'session_rate', 'gym_commission_percent', 'coach_commission_percent', 'is_approved'];
    protected function casts(): array {return ['specialties'=>'array','is_approved'=>'boolean'];}
    public function user(){return $this->belongsTo(User::class);}
    public function availabilities(){return $this->hasMany(TrainerAvailability::class);}
}
