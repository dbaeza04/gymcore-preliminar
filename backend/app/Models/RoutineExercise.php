<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class RoutineExercise extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['routine_id', 'exercise_id', 'position', 'sets', 'reps', 'suggested_weight_kg', 'rest_seconds'];
    public function routine(){return $this->belongsTo(Routine::class);}
    public function exercise(){return $this->belongsTo(Exercise::class);}
}
