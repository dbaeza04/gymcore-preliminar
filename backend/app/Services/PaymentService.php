<?php
namespace App\Services;
use App\Models\{Membership,MembershipPlan,Payment,Product,Sale,SaleItem,PersonalSession,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
class PaymentService {
 public function __construct(private MembershipService $memberships, private SessionConfirmation $sessions, private MercadoPago $mercadoPago) {}
 public function create(User $user,array $data): array {
  $kind=$data['kind']; $amount=(float)($data['amount']??0);
  if($kind==='membership') { $plan=MembershipPlan::where('is_active',true)->findOrFail($data['membership_plan_id']); $amount=(float)$plan->price; }
  elseif($kind==='product') { $product=Product::where('is_active',true)->findOrFail($data['product_id']); if($product->stock < (int)$data['quantity']) throw new \RuntimeException('Inventario insuficiente'); $amount=(float)$product->price*(int)$data['quantity']; }
  elseif($kind==='session') { if(empty($data['personal_session_id'])) throw new \InvalidArgumentException('La sesión personal es obligatoria'); $session=PersonalSession::findOrFail($data['personal_session_id']); if((int)$session->client_id!== (int)$user->id || $session->status!=='pending') throw new \RuntimeException('La sesión no pertenece al cliente o ya no está pendiente'); $amount=(float)$session->total_amount; }
  else throw new \InvalidArgumentException('Tipo de pago no soportado');
  if($amount<=0) throw new \InvalidArgumentException('Importe inválido');
  $provider=$data['provider']??'mercadopago';
  if(!in_array($provider,['mercadopago','google_pay','cash'],true)) throw new \InvalidArgumentException('Proveedor inválido');
  $metadata=['kind'=>$kind,'payload'=>$data,'sandbox_mode'=>false];
  $payment=Payment::create(['user_id'=>$user->id,'provider'=>$provider,'status'=>'pending','amount'=>$amount,'currency'=>'MXN','receipt_number'=>'GC-'.now()->format('ymd').'-'.Str::upper(Str::random(7)),'webhook_metadata'=>$metadata]);
  if($provider==='cash') { $this->finalize($payment,['cash_recorded'=>true]); return ['payment'=>$payment->fresh(),'checkout_url'=>null,'sandbox'=>false]; }
  if($provider==='mercadopago') {
    if ($this->mercadoPago->configured()) {
      $returnUrl = rtrim(config('app.frontend_url'), '/').'/app?section=store';
      $preference = $this->mercadoPago->request()->post('/checkout/preferences', [
        'items' => [['title' => $data['title'] ?? 'GymCore - '.$kind, 'quantity' => 1, 'unit_price' => $amount, 'currency_id' => 'MXN']],
        'external_reference' => (string) $payment->id,
        'notification_url' => rtrim(config('app.url'), '/').'/api/webhooks/mercadopago?source_news=webhooks',
        'back_urls' => ['success' => $returnUrl, 'pending' => $returnUrl, 'failure' => $returnUrl],
        'auto_return' => 'approved',
      ])->throw()->json();
      $payment->update(['provider_reference' => (string) $preference['id']]);
      return ['payment' => $payment->fresh(), 'checkout_url' => $preference['init_point'], 'preference_id' => $preference['id'], 'sandbox' => false];
    }
    if (filled(config('services.mercadopago.access_token')) || filled(config('services.mercadopago.webhook_secret'))) {
      throw new \RuntimeException('Verifica las credenciales y la firma del webhook de Mercado Pago.');
    }
    if (!app()->environment('local', 'pilot', 'testing') || !config('services.mercadopago.sandbox_fallback')) throw new \RuntimeException('Mercado Pago no está configurado');
    $metadata['sandbox_mode']=true;
  } elseif($provider==='google_pay') {
    if(!app()->environment('local', 'pilot', 'testing') || config('services.google_pay.environment')!=='TEST' || !config('services.google_pay.sandbox_fallback')) {
      throw new \RuntimeException('Google Pay está cerrado en PRODUCCIÓN hasta conectar un procesador que valide el token criptográficamente');
    }
    $metadata['sandbox_mode']=true;
  }
  $payment->update(['webhook_metadata'=>$metadata]);
  return ['payment'=>$payment->fresh(),'checkout_url'=>null,'sandbox'=>true];
 }
 public function finalize(Payment $payment,array $metadata=[]): Payment {
  return DB::transaction(function() use($payment,$metadata){ $p=Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail(); if($p->status==='paid') return $p;
   $meta=$p->webhook_metadata??[]; $kind=$meta['kind']??null; $payload=$meta['payload']??[]; $user=User::findOrFail($p->user_id);
   if($kind==='membership') { $plan=MembershipPlan::findOrFail($payload['membership_plan_id']); $membership=$this->memberships->activate($user,$plan,$payload['duration_days']??null); $p->payable()->associate($membership); }
   if($kind==='product') { $product=Product::whereKey($payload['product_id'])->lockForUpdate()->firstOrFail(); $qty=(int)$payload['quantity']; if($product->stock<$qty) throw new \RuntimeException('Inventario insuficiente al confirmar'); $product->decrement('stock',$qty); $sale=Sale::create(['user_id'=>$user->id,'status'=>'paid','total'=>$p->amount,'payment_method'=>$p->provider]); SaleItem::create(['sale_id'=>$sale->id,'product_id'=>$product->id,'quantity'=>$qty,'unit_price'=>$product->price,'subtotal'=>$p->amount]); $p->update(['payable_type'=>Sale::class,'payable_id'=>$sale->id]); }
   if($kind==='session' && !empty($payload['personal_session_id'])) { $session=PersonalSession::whereKey($payload['personal_session_id'])->lockForUpdate()->firstOrFail(); if((int)$session->client_id!==(int)$p->user_id || $session->status!=='pending') throw new \RuntimeException('La sesión ya no está disponible para este pago'); $session->update(['status'=>'confirmed']); $p->update(['payable_type'=>PersonalSession::class,'payable_id'=>$session->id]); $this->sessions->notify($session, (bool) ($meta['sandbox_mode'] ?? false)); }
   $p->update(['status'=>'paid','paid_at'=>now(),'webhook_metadata'=>array_merge($meta,$metadata)]); return $p->fresh();
  });
 }
}
