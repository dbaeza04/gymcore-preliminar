<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Routine extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['trainer_id', 'client_id', 'name', 'goal', 'level', 'days_per_week', 'is_template', 'notes'];
    protected function casts(): array {return ['is_template'=>'boolean'];}
    public function trainer(){return $this->belongsTo(User::class,'trainer_id');}
    public function client(){return $this->belongsTo(User::class,'client_id');}
    public function exercises(){return $this->hasMany(RoutineExercise::class)->orderBy('position');}
}
