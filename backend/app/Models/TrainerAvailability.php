<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class TrainerAvailability extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['trainer_profile_id', 'weekday', 'starts_at', 'ends_at', 'is_available'];
    protected function casts(): array {return ['is_available'=>'boolean'];}
    public function trainerProfile(){return $this->belongsTo(TrainerProfile::class);}
}
