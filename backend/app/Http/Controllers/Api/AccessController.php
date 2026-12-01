<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\{GymAccessLog, Membership, Payment, User}; use Illuminate\Http\Request; use Illuminate\Support\Facades\Cache; use Illuminate\Support\Str;
class AccessController extends Controller { public function status(){ $current=GymAccessLog::whereNull('checked_out_at')->count();$max=(int)env('GYM_CAPACITY',80);$percentage=$max>0?round(100*$current/$max):100;return response()->json(['current'=>$current,'maximum'=>$max,'percentage'=>$percentage,'status'=>$max<=0||$current/$max>=.9?'red':($current/$max>=.7?'yellow':'green')]);}
 public function checkin(Request $r){$r->validate(['method'=>'sometimes|in:qr','qr_token'=>'required|string']);$u=$r->user();if($this->consumeQr($r->input('qr_token'))!==$u->id)return response()->json(['message'=>'Código QR vencido, inválido o ya utilizado. Actualiza tu código.'],422);$active=GymAccessLog::where('user_id',$u->id)->whereNull('checked_out_at')->latest()->first();if($active){$active->update(['checked_out_at'=>now()]);return response()->json(['action'=>'checkout','log'=>$active,'capacity'=>$this->capacity()]);}
 if($u->role==='client'&&($u->frozenMembership()->exists()||!$u->currentMembership()->exists()))return response()->json(['message'=>'Membresía no vigente. Contacta a recepción.'],403);
 $this->ensurePaidAccess($u);
 $max=(int)env('GYM_CAPACITY',80);if(GymAccessLog::whereNull('checked_out_at')->count()>=$max)return response()->json(['message'=>'El gimnasio alcanzó su aforo máximo'],409);$log=GymAccessLog::create(['user_id'=>$u->id,'checked_in_at'=>now(),'method'=>$r->input('method','qr')]);return response()->json(['action'=>'checkin','log'=>$log,'capacity'=>$this->capacity()],201);}
 private function consumeQr(?string $token): ?int {
  if(!$token)return null;$decoded=base64_decode($token,true);if(!$decoded)return null;$parts=explode('|',$decoded);if(count($parts)!==4)return null;
  [$id,$expires,$nonce,$signature]=$parts;$body=$id.'|'.$expires.'|'.$nonce;
  if(!ctype_digit($id)||!ctype_digit($expires)||(int)$expires<now()->timestamp||!hash_equals(hash_hmac('sha256',$body,config('app.key')),$signature))return null;
  $stored=Cache::lock('gymcore_qr_lock:'.$nonce,5)->get(fn()=>Cache::pull('gymcore_qr:'.$nonce));
  return (int)$stored===(int)$id?(int)$id:null;
 }
 private function capacity(){ $n=GymAccessLog::whereNull('checked_out_at')->count();return ['current'=>$n,'maximum'=>(int)env('GYM_CAPACITY',80)];}
 public function adminToggle(Request $r){$d=$r->validate(['qr_token'=>'nullable|string','email'=>'nullable|email']);$target=null;if(!empty($d['qr_token'])){$id=$this->consumeQr($d['qr_token']);if(!$id)return response()->json(['message'=>'QR vencido, inválido o ya utilizado'],422);$target=User::find($id);}elseif(!empty($d['email'])){$target=\App\Models\User::where('email',$d['email'])->first();}if(!$target)return response()->json(['message'=>'Usuario no encontrado'],404);$active=GymAccessLog::where('user_id',$target->id)->whereNull('checked_out_at')->latest()->first();if($active){$active->update(['checked_out_at'=>now()]);return response()->json(['action'=>'checkout','user'=>$target->only('id','name','email'),'capacity'=>$this->capacity()]);}abort_if($target->disabled_at,403,'La cuenta está desactivada.');if($target->role==='client'&&($target->frozenMembership()->exists()||!$target->currentMembership()->exists()))return response()->json(['message'=>'Acceso rechazado: membresía no vigente'],403);if(!empty($d['qr_token']))$this->ensurePaidAccess($target);$max=(int)env('GYM_CAPACITY',80);if(GymAccessLog::whereNull('checked_out_at')->count()>=$max)return response()->json(['message'=>'Aforo máximo alcanzado'],409);$log=GymAccessLog::create(['user_id'=>$target->id,'checked_in_at'=>now(),'method'=>'admin']);return response()->json(['action'=>'checkin','user'=>$target->only('id','name','email'),'log'=>$log,'capacity'=>$this->capacity()],201);}
 public function qr(Request $r){$u=$r->user();$this->ensurePaidAccess($u);$expiry=now()->addMinutes(2);$expires=$expiry->timestamp;$nonce=Str::random(24);$body=$u->id.'|'.$expires.'|'.$nonce;Cache::put('gymcore_qr:'.$nonce,$u->id,$expiry);$token=base64_encode($body.'|'.hash_hmac('sha256',$body,config('app.key')));return response()->json(['token'=>$token,'expires_at'=>$expiry->toISOString()]);}

    private function ensurePaidAccess(User $user): void
    {
        abort_unless($user->role === 'client', 403, 'El QR está disponible para socios.');
        abort_if($user->frozenMembership()->exists(), 403, 'Tu membresía está congelada. Contacta a recepción.');

        $membership = $user->currentMembership()->first();
        $payments = Payment::where('user_id', $user->id)
            ->where('payable_type', Membership::class)
            ->where('payable_id', $membership?->id)
            ->where('status', 'paid');

        if (!app()->environment('local', 'pilot', 'testing')) {
            $payments->where(fn ($query) => $query
                ->whereNull('webhook_metadata->sandbox_mode')
                ->orWhere('webhook_metadata->sandbox_mode', false));
        }

        abort_unless($membership && $payments->exists(), 403,
            'Tu código QR se habilita cuando se confirma el pago de tu membresía vigente.');
    }
}
