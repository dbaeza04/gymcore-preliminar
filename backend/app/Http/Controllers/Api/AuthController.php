<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\User; use Illuminate\Http\Request; use Illuminate\Support\Facades\{Auth,Hash,Http,Validator}; use Laravel\Socialite\Facades\Socialite;
class AuthController extends Controller {
 public function login(Request $r){$v=$r->validate(['email'=>'required|email','password'=>'required|string']);$u=User::where('email',\Illuminate\Support\Str::lower($v['email']))->first();if(!$u||!$u->password||!Hash::check($v['password'],$u->password))return response()->json(['message'=>'Correo o contraseña incorrectos'],422);return $this->token($u);}
 public function google(Request $r){$r->validate(['credential'=>'required|string']);$res=Http::timeout(8)->get('https://oauth2.googleapis.com/tokeninfo',['id_token'=>$r->credential]);if(!$res->successful())return response()->json(['message'=>'Token de Google inválido'],401);$g=$res->json();if(!config('services.google.client_id')||($g['aud']??null)!==config('services.google.client_id')||($g['email_verified']??'false')!=='true'||empty($g['email']))return response()->json(['message'=>'La audiencia del token de Google no coincide'],401);$u=User::firstOrNew(['email'=>$g['email']??'']);if(!$u->exists){$u->name=$g['name']??'Usuario GymCore';$u->google_id=$g['sub']??null;$u->avatar_url=$g['picture']??null;$u->email_verified_at=now();$u->role='client';$u->onboarding_completed=false;$u->save();}else{$u->update(['google_id'=>$g['sub']??$u->google_id,'avatar_url'=>$g['picture']??$u->avatar_url]);}return $this->token($u);}
 public function googleRedirect(){return Socialite::driver('google')->stateless()->redirect();}
 public function googleCallback(){try{$g=Socialite::driver('google')->stateless()->user();$u=User::firstOrCreate(['email'=>$g->getEmail()],['name'=>$g->getName()??'Usuario','google_id'=>$g->getId(),'avatar_url'=>$g->getAvatar(),'email_verified_at'=>now(),'role'=>'client']);abort_if($u->disabled_at,403);$u->update(['google_id'=>$g->getId(),'avatar_url'=>$g->getAvatar()]);return redirect(env('FRONTEND_URL','http://localhost:5173').'/auth/callback?token='.$u->createToken('gymcore')->plainTextToken);}catch(\Throwable $e){return redirect(env('FRONTEND_URL','http://localhost:5173').'/login?oauth=failed');}}
 private function token(User $u){abort_if($u->disabled_at,403,'Esta cuenta está desactivada.');return response()->json(['token'=>$u->createToken('gymcore')->plainTextToken,'user'=>$u,'onboarding_required'=>!$u->onboarding_completed]);}
 public function me(Request $r){return response()->json(['user'=>$r->user()->load('memberships.plan','trainerProfile')]);}
 public function logout(Request $r){$r->user()->currentAccessToken()?->delete();return response()->json(['message'=>'Sesión cerrada']);}
 public function onboarding(Request $r){
  $u=$r->user();
  if($u->onboarding_completed)return response()->json(['message'=>'El onboarding ya fue completado'],409);
  $d=$r->validate(['role'=>'nullable|in:client,trainer','age'=>'nullable|integer|min:14|max:100','weight_kg'=>'nullable|numeric|min:25|max:350','height_cm'=>'nullable|numeric|min:100|max:250','primary_goal'=>'nullable|string|max:100','previous_injuries'=>'nullable|array','previous_injuries.*'=>'string|max:120','invitation_code'=>'nullable|string']);
  $role=$d['role']??'client';
  if($role==='trainer')$u->coach_approval_status=hash_equals((string)env('COACH_INVITATION_CODE'),(string)($d['invitation_code']??''))&&(string)env('COACH_INVITATION_CODE')!==''&&(string)env('COACH_INVITATION_CODE')!=='GYMCORE-COACH-2026'?'approved':'pending';
  unset($d['invitation_code']);$u->fill($d);$u->role=$role;$u->onboarding_completed=true;$u->save();
  if($role==='trainer')$u->trainerProfile()->firstOrCreate([],['session_rate'=>350,'gym_commission_percent'=>20,'coach_commission_percent'=>80,'is_approved'=>$u->coach_approval_status==='approved']);
  return response()->json(['user'=>$u->fresh(),'message'=>'Perfil completado']);
 }
}
