<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Product extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['name', 'sku', 'description', 'price', 'stock', 'min_stock', 'is_active'];
    protected function casts(): array {return ['is_active'=>'boolean','price'=>'decimal:2'];}
}
