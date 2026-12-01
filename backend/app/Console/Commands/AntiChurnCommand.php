<?php
namespace App\Console\Commands;
use App\Models\User;
use App\Notifications\GymCoreNotification;
use Illuminate\Console\Command;
class AntiChurnCommand extends Command {
 protected $signature='gymcore:anti-churn';
 protected $description='Detecta miembros activos con más de diez días sin registrar acceso.';
 public function handle(): int { $users=User::where('role','client')->whereHas('memberships',fn($q)=>$q->where('status','active')->whereDate('ends_at','>=',today()))->whereDoesntHave('accessLogs',fn($q)=>$q->where('checked_in_at','>=',now()->subDays(10)))->get(); foreach($users as $user){$user->notify(new GymCoreNotification('anti_churn_offer',['message'=>'Te extrañamos. Vuelve a entrenar esta semana y retoma tu progreso.','coupon'=>'REGRESA10']));} $this->info($users->count().' clientes notificados.'); return self::SUCCESS; }
}
