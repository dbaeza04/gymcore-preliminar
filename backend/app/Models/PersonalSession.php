<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class PersonalSession extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['trainer_id', 'client_id', 'starts_at', 'duration_minutes', 'total_amount', 'gym_commission', 'coach_commission', 'status'];
    protected function casts(): array {return ['starts_at'=>'datetime'];}
    public function trainer(){return $this->belongsTo(User::class,'trainer_id');}
    public function client(){return $this->belongsTo(User::class,'client_id');}
}
