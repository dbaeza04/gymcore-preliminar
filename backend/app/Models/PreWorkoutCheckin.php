<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class PreWorkoutCheckin extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'state', 'pain_zones', 'pain_intensity', 'notes', 'reported_at'];
    protected function casts(): array {return ['pain_zones'=>'array','reported_at'=>'datetime'];}
    public function user(){return $this->belongsTo(User::class);}
}
