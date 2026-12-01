<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Sale extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'cashier_id', 'status', 'total', 'payment_method'];
    public function items(){return $this->hasMany(SaleItem::class);}
}
