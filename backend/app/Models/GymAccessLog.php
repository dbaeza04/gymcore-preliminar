<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class GymAccessLog extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'checked_in_at', 'checked_out_at', 'method'];
    protected function casts(): array {return ['checked_in_at'=>'datetime','checked_out_at'=>'datetime'];}
    public function user(){return $this->belongsTo(User::class);}
}
