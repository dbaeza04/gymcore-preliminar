<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Exercise extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['name', 'muscle_group', 'equipment', 'instructions', 'contraindications', 'demo_url'];
    protected function casts(): array {return ['contraindications'=>'array'];}
    public function routineExercises(){return $this->hasMany(RoutineExercise::class);}
}
