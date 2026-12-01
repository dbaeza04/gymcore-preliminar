<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\{User,PreWorkoutCheckin,Routine,Exercise,RoutineExercise,PersonalSession,TrainerAvailability}; use Illuminate\Http\Request; use Illuminate\Support\Facades\DB;
use App\Services\CoachingAccess;
class CoachController extends Controller { public function __construct(private \App\Services\PaymentService $payments){} public function clients(Request $request)
 {
     $members = User::where('role', 'client')->with([
         'currentMembership.plan',
         'memberships' => fn ($query) => $query->latest()->limit(1),
     ]);
     $assigned = CoachingAccess::members($request->user());
     if ($request->boolean('pain')) {
         $members->whereIn('users.id', (clone $assigned)->select('users.id')->getQuery())
             ->whereHas('checkins', fn ($query) => $query->whereDate('reported_at', today())
                 ->where(fn ($record) => $record->where('state', 'pain')->orWhere('pain_intensity', '>', 0)));
     }
     if ($request->filled('search')) {
         $term = (string) $request->input('search');
         $members->where(fn ($query) => $query->whereLike('name', '%'.$term.'%')->orWhereLike('email', '%'.$term.'%'));
     }
     if ($request->filled('goal')) {
         $members->where('primary_goal', $request->input('goal'));
     }

     $page = $members->orderBy('name')->orderBy('id')->paginate(30);
     $visibleIds = $assigned->whereIn('users.id', $page->getCollection()->modelKeys())->pluck('users.id')->all();
     $page->getCollection()->load([
         'checkins' => fn ($query) => $query->whereIn('user_id', $visibleIds)->latest('reported_at')->limit(1),
     ]);
     $page->through(fn (User $member) => in_array($member->id, $visibleIds, true)
         ? $member
         : $member->makeHidden(['previous_injuries', 'age', 'weight_kg', 'height_cm']));

     return response()->json(['data' => $page]);
 }
 public function exercises(){return response()->json(['data'=>Exercise::orderBy('muscle_group')->orderBy('name')->get()]);}
 public function suggestRoutine(Request $r){$d=$r->validate(['client_id'=>'required|exists:users,id','goal'=>'required|string','days_per_week'=>'required|integer|min:1|max:7','level'=>'required|in:beginner,intermediate,advanced','equipment'=>'nullable|array']);$client=CoachingAccess::members($r->user())->find($d['client_id']);abort_unless($client,403,'La rutina asistida requiere un alumno que ya tengas asignado.');$injuries=array_map('strtolower',$client->previous_injuries??[]);$query=Exercise::query();if(!empty($d['equipment']))$query->whereIn('equipment',$d['equipment']);$all=$query->get()->filter(function($ex)use($injuries){$contra=array_map('strtolower',$ex->contraindications??[]);foreach($injuries as $injury)foreach($contra as $c)if(str_contains($injury,$c)||str_contains($c,$injury))return false;return true;})->groupBy('muscle_group');$selected=$all->flatMap(fn($g)=>$g->take(max(1,(int)ceil(6/$d['days_per_week']))))->take(6)->values();return response()->json(['name'=>'Rutina '.$d['goal'],'level'=>$d['level'],'days_per_week'=>$d['days_per_week'],'exercises'=>$selected->map(fn($e)=>['exercise_id'=>$e->id,'exercise'=>$e,'sets'=>3,'reps'=>'10-12','suggested_weight_kg'=>null,'rest_seconds'=>75])]);}
 public function availability(Request $r){$d=$r->validate(['slots'=>'required|array','slots.*.weekday'=>'required|integer|min:0|max:6','slots.*.starts_at'=>'required|date_format:H:i','slots.*.ends_at'=>'required|date_format:H:i']);$profile=$r->user()->trainerProfile()->firstOrCreate([]);$profile->availabilities()->delete();$profile->availabilities()->createMany($d['slots']);return response()->json(['data'=>$profile->load('availabilities')]);}
 public function sessions(Request $r){return response()->json(['data'=>PersonalSession::with('client:id,name')->where('trainer_id',$r->user()->id)->orderBy('starts_at')->get()]);}

 public function marketplace(){return response()->json(['data'=>User::where('role','trainer')->whereNull('disabled_at')->where('coach_approval_status','approved')->with('trainerProfile.availabilities')->orderBy('name')->get()]);}
 public function bookSession(Request $r){if($r->user()->role!=='client')return response()->json(['message'=>'Solo los clientes pueden reservar sesiones'],403);$d=$r->validate(['trainer_id'=>'required|exists:users,id','starts_at'=>'required|date|after:now','duration_minutes'=>'nullable|integer|min:30|max:120','provider'=>'required|in:mercadopago,google_pay']);$trainer=User::where('role','trainer')->whereNull('disabled_at')->where('coach_approval_status','approved')->with('trainerProfile.availabilities')->findOrFail($d['trainer_id']);$profile=$trainer->trainerProfile;if($trainer->id===$r->user()->id)return response()->json(['message'=>'No puedes reservar una sesión contigo mismo'],422);if(!$profile||!$profile->is_approved)return response()->json(['message'=>'Coach no disponible'],422);$start=\Illuminate\Support\Carbon::parse($d['starts_at']);$duration=(int)($d['duration_minutes']??60);$end=$start->copy()->addMinutes($duration);$weekday=(int)$start->dayOfWeek;$slot=$profile->availabilities->first(fn($a)=>(int)$a->weekday===$weekday&&$a->is_available&&$start->format('H:i:s')>=$a->starts_at&&$end->format('H:i:s')<=$a->ends_at);if(!$slot)return response()->json(['message'=>'El coach no tiene disponibilidad en ese horario'],422);$busy=PersonalSession::where('trainer_id',$trainer->id)->whereIn('status',['pending','confirmed'])->get()->contains(function($s)use($start,$end){$sStart=\Illuminate\Support\Carbon::parse($s->starts_at);$sEnd=$sStart->copy()->addMinutes($s->duration_minutes);return $start<$sEnd&&$end>$sStart;});if($busy)return response()->json(['message'=>'El horario ya fue reservado'],409);$amount=(float)$profile->session_rate;$session=PersonalSession::create(['trainer_id'=>$trainer->id,'client_id'=>$r->user()->id,'starts_at'=>$start,'duration_minutes'=>$duration,'total_amount'=>$amount,'gym_commission'=>round($amount*(float)$profile->gym_commission_percent/100,2),'coach_commission'=>round($amount*(float)$profile->coach_commission_percent/100,2),'status'=>'pending']);try{$checkout=$this->payments->create($r->user(),['kind'=>'session','provider'=>$d['provider'],'amount'=>$amount,'personal_session_id'=>$session->id,'title'=>'Sesión personal con '.$trainer->name]);return response()->json(['session'=>$session,'checkout'=>$checkout],201);}catch(\Throwable $e){$session->update(['status'=>'cancelled']);return response()->json(['message'=>$e->getMessage()],422);}}
 public function updateProfile(Request $r){$d=$r->validate(['bio'=>'nullable|string|max:2000','specialties'=>'nullable|array','specialties.*'=>'string|max:80','session_rate'=>'required|numeric|min:0|max:10000']);$profile=$r->user()->trainerProfile()->firstOrCreate([]);$profile->update($d);return response()->json(['profile'=>$profile->fresh()]);}
}
