<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller; use App\Models\{User,Membership,Machine,MachineMaintenanceLog,Product,Payment,MembershipPlan,PreWorkoutCheckin,GymAccessLog}; use Illuminate\Http\Request; use Illuminate\Support\Facades\{DB,Validator};
use App\Services\MembershipService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;
use Illuminate\Validation\{Rule, ValidationException};

class AdminController extends Controller {
 public function users(Request $request)
 {
     $input = $request->validate(['search' => 'nullable|string|max:255']);
     $search = trim($input['search'] ?? '');
     $users = User::with('memberships.plan', 'trainerProfile', 'currentMembership.plan', 'frozenMembership.plan', 'renewalBase.plan')
         ->orderBy('name')->orderBy('id');

     if ($search !== '') {
         $users->where(fn ($query) => $query
             ->whereLike('name', '%'.$search.'%')
             ->orWhereLike('email', '%'.$search.'%'));
     }

     return response()->json(['data' => $users->paginate(50)]);
 }

 public function storeUser(Request $request)
 {
     $email = $request->input('email');
     if (is_string($email)) {
         $request->merge(['email' => Str::lower(trim($email))]);
     }
     $data = $request->validate([
         'name' => 'required|string|max:255',
         'email' => 'required|email|max:255|unique:users,email',
         'password' => ['bail', 'required', 'string', 'min:12', function ($attribute, $value, $fail) {
             if (strlen($value) > 72 || str_contains($value, chr(0))) {
                 $fail('La contraseña debe tener como máximo 72 bytes y no puede contener caracteres nulos.');
             }
         }],
     ]);

     try {
         $user = User::create($data + ['role' => 'client']);
     } catch (UniqueConstraintViolationException $exception) {
         throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado.']);
     }

     return response()->json(['user' => $user->refresh()], 201);
 }

 public function storeMembership(Request $request, User $user, MembershipService $memberships)
 {
     $data = $request->validate([
         'membership_plan_id' => 'required|integer|min:1',
         'expected_membership_id' => 'present|nullable|integer|min:1',
     ]);

     $membership = $memberships->activateAtReception(
         $user,
         (int) $data['membership_plan_id'],
         isset($data['expected_membership_id']) ? (int) $data['expected_membership_id'] : null,
     );

     return response()->json(['membership' => $membership], 201);
 }

 public function updateUser(Request $request, User $user)
 {
     $changes = $request->validate([
         'name' => 'sometimes|string',
         'email' => 'sometimes|email|unique:users,email,'.$user->id,
         'role' => 'sometimes|in:admin,trainer,client',
         'coach_approval_status' => 'sometimes|in:pending,approved,rejected',
     ]);

     DB::transaction(function () use ($user, $changes) {
         if (($changes['role'] ?? null) === 'trainer' && $user->role !== 'trainer') {
             $changes += ['coach_approval_status' => 'pending'];
         }
         $user->update($changes);
         if (isset($changes['coach_approval_status'])) {
             $approved = $changes['coach_approval_status'] === 'approved';
             if ($user->role === 'trainer' && $approved) {
                 $user->trainerProfile()->updateOrCreate([], ['is_approved' => true]);
             } else {
                 $user->trainerProfile()->update(['is_approved' => $approved]);
             }
         }
     });

     return response()->json(['user' => $user->fresh()]);
 }
 public function plans(){return response()->json(['data'=>MembershipPlan::all()]);} public function storePlan(Request $r){$d=$r->validate(['name'=>'required|string','description'=>'nullable|string','duration_days'=>'required|integer|min:1','price'=>'required|numeric|min:0','benefits'=>'nullable|array','is_active'=>'boolean']);return response()->json(['plan'=>MembershipPlan::create($d)],201);}
 public function machines(Request $r){$machines=Machine::with('maintenanceLogs')->orderBy('name');if(!$r->boolean('include_archived'))$machines->whereNull('archived_at');return response()->json(['data'=>$machines->get()]);} public function storeMachine(Request $r){$d=$r->validate(['name'=>'required|string','category'=>'required|string','serial_number'=>'nullable|string|unique:machines,serial_number','status'=>'required|in:operational,maintenance,out_of_service','next_maintenance_at'=>'nullable|date','notes'=>'nullable|string']);return response()->json(['machine'=>Machine::create($d)],201);} public function updateMachine(Request $r,Machine $machine){$d=$r->validate(['name'=>'sometimes|string','category'=>'sometimes|string','serial_number'=>['sometimes','nullable','string',Rule::unique('machines','serial_number')->ignore($machine)],'status'=>'sometimes|in:operational,maintenance,out_of_service','next_maintenance_at'=>'nullable|date','notes'=>'nullable|string']);$machine->update($d);return response()->json(['machine'=>$machine]);} public function maintenance(Request $r,Machine $machine){abort_if($machine->archived_at,422,'La máquina está archivada.');$d=$r->validate(['description'=>'required|string','status'=>'nullable|in:open,in_progress,completed','cost'=>'nullable|numeric|min:0']);$log=$machine->maintenanceLogs()->create($d+['reported_by'=>$r->user()->id]);if(($d['status']??'open')!=='completed')$machine->update(['status'=>'maintenance']);return response()->json(['log'=>$log],201);}
 public function storeProduct(Request $r){$d=$r->validate(['name'=>'required|string','sku'=>'required|string|unique:products,sku','description'=>'nullable|string','price'=>'required|numeric|min:0','stock'=>'required|integer|min:0','min_stock'=>'required|integer|min:0','is_active'=>'boolean']);return response()->json(['product'=>Product::create($d)],201);}
 public function updateProduct(Request $request, Product $product)
 {
     $price = ['numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'];
     $stock = ['integer', 'min:0', 'max:4294967295'];
     $data = $request->validate([
         'name' => 'sometimes|string',
         'description' => 'nullable|string',
         'sku' => ['sometimes', 'required', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($product)],
         'price' => ['sometimes', ...$price],
         'stock' => ['sometimes', ...$stock],
         'min_stock' => 'sometimes|integer|min:0',
         'is_active' => 'boolean',
         'expected' => 'sometimes|array:price,stock',
         'expected.price' => ['sometimes', ...$price],
         'expected.stock' => ['sometimes', ...$stock],
     ], [], [
         'price' => 'precio',
         'stock' => 'stock',
     ]);
     $expected = $data['expected'] ?? [];
     unset($data['expected']);

     $current = DB::transaction(function () use ($product, $data, $expected) {
         $current = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();

         foreach ($expected as $field => $previous) {
             $value = (float) $current->$field;
             $alreadyApplied = array_key_exists($field, $data) && $value === (float) $data[$field];
             abort_if($value !== (float) $previous && !$alreadyApplied, 409,
                 'El producto cambió mientras lo editabas. Cierra el editor y vuelve a abrirlo para revisar los valores actuales.');
         }

         $current->update($data);

         return $current;
     });

     return response()->json(['product' => $current]);
 }
 public function pos(Request $r){$d=$r->validate(['items'=>'required|array|min:1','items.*.product_id'=>'required|exists:products,id','items.*.quantity'=>'required|integer|min:1','payment_method'=>'required|in:cash']);return DB::transaction(function()use($r,$d){$sale=\App\Models\Sale::create(['cashier_id'=>$r->user()->id,'status'=>'paid','total'=>0,'payment_method'=>$d['payment_method']]);$total=0;foreach($d['items'] as $line){$p=Product::whereKey($line['product_id'])->lockForUpdate()->firstOrFail();abort_unless($p->is_active,422,'El producto '.$p->name.' está archivado.');abort_if($p->stock<$line['quantity'],422,'Stock insuficiente para '.$p->name);$sub=$p->price*$line['quantity'];$p->decrement('stock',$line['quantity']);$sale->items()->create(['product_id'=>$p->id,'quantity'=>$line['quantity'],'unit_price'=>$p->price,'subtotal'=>$sub]);$total+=$sub;}$sale->update(['total'=>$total]);Payment::create(['user_id'=>$r->user()->id,'payable_type'=>\App\Models\Sale::class,'payable_id'=>$sale->id,'provider'=>$d['payment_method'],'status'=>'paid','amount'=>$total,'currency'=>'MXN','receipt_number'=>'GC-POS-'.now()->format('ymdHis').'-'.$sale->id,'paid_at'=>now(),'webhook_metadata'=>['source'=>'admin_pos']]);return response()->json(['sale'=>$sale->load('items.product')],201);});}
 public function churn(){ $inactive=User::where('role','client')->whereHas('memberships',fn($q)=>$q->where('status','active')->whereDate('ends_at','>=',today()))->whereDoesntHave('accessLogs',fn($q)=>$q->where('checked_in_at','>=',now()->subDays(10)))->get();return response()->json(['data'=>$inactive->map(fn($u)=>['id'=>$u->id,'name'=>$u->name,'email'=>$u->email,'last_visit'=>$u->accessLogs()->latest('checked_in_at')->value('checked_in_at')])]);}
 public function reengage(Request $r,User $user){$d=$r->validate(['message'=>'nullable|string|max:500','coupon'=>'nullable|string|max:40']);$user->notify(new \App\Notifications\GymCoreNotification('anti_churn_offer',['message'=>$d['message']??'Te extrañamos. Vuelve esta semana y retoma tu progreso.','coupon'=>$d['coupon']??null]));return response()->json(['message'=>'Notificación guardada y enviada a la bandeja del cliente']);}
 public function payments(){return response()->json(['data'=>Payment::with('user:id,name,email')->latest()->paginate(50),'month_total'=>Payment::where('status','paid')->whereMonth('paid_at',now()->month)->sum('amount')]);}
 public function notifications(Request $r){return response()->json(['data'=>$r->user()->notifications()->latest()->limit(50)->get()]);} public function markRead(Request $r,string $id){$n=$r->user()->notifications()->findOrFail($id);$n->markAsRead();return response()->json(['notification'=>$n]);}
}
