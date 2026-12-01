<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class ClassSchedule extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['group_class_id', 'starts_at', 'duration_minutes', 'capacity'];
    protected function casts(): array {return ['starts_at'=>'datetime'];}
    public function groupClass(){return $this->belongsTo(GroupClass::class);}
    public function bookings(){return $this->hasMany(ClassBooking::class);}
}
