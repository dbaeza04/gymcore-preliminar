<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class WorkoutLog extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'routine_id', 'completed_at', 'duration_seconds', 'notes'];
    protected function casts(): array {return ['completed_at'=>'datetime'];}
    public function sets(){return $this->hasMany(WorkoutSetLog::class);}
    public function user(){return $this->belongsTo(User::class);}
}
