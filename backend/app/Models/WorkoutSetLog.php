<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class WorkoutSetLog extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['workout_log_id', 'exercise_id', 'set_number', 'weight_kg', 'reps', 'completed'];
    protected function casts(): array {return ['completed'=>'boolean'];}
    public function exercise(){return $this->belongsTo(Exercise::class);}
}
