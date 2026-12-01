<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class WearableMetric extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['wearable_connection_id', 'measured_at', 'heart_rate', 'calories', 'steps', 'effort_zones'];
    protected function casts(): array {return ['measured_at'=>'datetime','effort_zones'=>'array'];}
}
