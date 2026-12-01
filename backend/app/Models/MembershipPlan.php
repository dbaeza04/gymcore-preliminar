<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class MembershipPlan extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['name', 'description', 'duration_days', 'price', 'benefits', 'is_active'];
    protected function casts(): array {return ['benefits'=>'array','is_active'=>'boolean','price'=>'decimal:2'];}
    public function memberships(){return $this->hasMany(Membership::class);}
}
