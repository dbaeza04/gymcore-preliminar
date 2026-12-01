<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class ClassBooking extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['class_schedule_id', 'user_id', 'spot_number', 'status', 'cancelled_at'];
    protected function casts(): array {return ['cancelled_at'=>'datetime'];}
    public function schedule(){return $this->belongsTo(ClassSchedule::class,'class_schedule_id');}
    public function user(){return $this->belongsTo(User::class);}
}
