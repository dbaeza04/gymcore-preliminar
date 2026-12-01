<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class GroupClass extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['trainer_id', 'name', 'description', 'capacity', 'room_map_type', 'is_active'];
    protected function casts(): array {return ['is_active'=>'boolean'];}
    public function schedules(){return $this->hasMany(ClassSchedule::class);}
}
