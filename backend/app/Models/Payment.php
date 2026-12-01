<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['user_id', 'payable_type', 'payable_id', 'provider', 'status', 'amount', 'currency', 'provider_reference', 'receipt_number', 'webhook_metadata', 'paid_at'];
    protected function casts(): array {return ['webhook_metadata'=>'array','paid_at'=>'datetime','amount'=>'decimal:2'];}
    public function payable(){return $this->morphTo();}
    public function user(){return $this->belongsTo(User::class);}
}
