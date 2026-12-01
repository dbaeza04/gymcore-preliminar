<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class WearableConnection extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'provider', 'external_id', 'access_token', 'refresh_token', 'connected_at'];
    protected $hidden = ['user_id', 'external_id', 'access_token', 'refresh_token'];
    protected function casts(): array {return ['connected_at'=>'datetime', 'refresh_token'=>'encrypted'];}
    public function metrics(){return $this->hasMany(WearableMetric::class);}
}
