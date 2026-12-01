<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class Machine extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['name', 'category', 'serial_number', 'status', 'next_maintenance_at', 'notes'];
    protected function casts(): array {return ['next_maintenance_at'=>'date','archived_at'=>'datetime'];}
    public function maintenanceLogs(){return $this->hasMany(MachineMaintenanceLog::class);}
}
