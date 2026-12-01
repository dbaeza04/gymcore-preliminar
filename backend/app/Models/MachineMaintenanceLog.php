<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class MachineMaintenanceLog extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['machine_id', 'reported_by', 'description', 'status', 'performed_at', 'cost'];
    protected function casts(): array {return ['performed_at'=>'datetime'];}
    public function machine(){return $this->belongsTo(Machine::class);}
}
