<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaidAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    private function member(): User
    {
        return User::create([
            'name' => 'Socio de prueba',
            'email' => Str::uuid().'@gymcore.test',
            'password' => 'test-password',
            'role' => 'client',
        ]);
    }

    public function test_registered_member_gets_no_access_code_before_a_verified_payment(): void
    {
        $this->configureProvider();
        $plan = $this->plan();
        $member = $this->postJson('/api/auth/register', [
            'name' => 'Socio Nuevo',
            'email' => 'nuevo@gymcore.test',
            'password' => 'contraseña-de-prueba',
            'password_confirmation' => 'contraseña-de-prueba',
        ])->assertCreated();
        $this->withToken($member->json('token'));
        $this->getJson('/api/access/qr')->assertForbidden()->assertJsonMissingPath('token');

        $status = 'pending';
        $amount = 499;
        $liveMode = false;
        $paymentId = null;
        Http::fake(function (Request $request) use (&$paymentId, &$status, &$amount, &$liveMode) {
            if ($request->url() === 'https://api.mercadopago.com/checkout/preferences') {
                $this->assertSame(499.0, (float) $request['items'][0]['unit_price']);
                return Http::response(['id' => 'preference-1', 'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect']);
            }
            $this->assertSame('https://api.mercadopago.com/v1/payments/1001', $request->url());

            return Http::response([
                'id' => 1001, 'external_reference' => (string) $paymentId,
                'status' => $status, 'transaction_amount' => $amount, 'currency_id' => 'MXN', 'live_mode' => $liveMode,
            ]);
        });
        $paymentId = $this->postJson('/api/payments', [
            'provider' => 'mercadopago', 'kind' => 'membership', 'membership_plan_id' => $plan->id,
        ])->assertCreated()->assertJsonPath('sandbox', false)->json('payment.id');
        $this->postJson('/api/payments/'.$paymentId.'/sandbox-confirm')->assertNotFound();
        $this->postJson('/api/webhooks/mercadopago?data.id=1001&type=payment', ['data' => ['id' => 1001]])
            ->assertUnauthorized();
        $this->webhook('payment', '1001')->assertOk();
        $this->getJson('/api/access/qr')->assertForbidden()->assertJsonMissingPath('token');

        $status = 'approved';
        $amount = 1;
        $this->webhook('payment', '1001')->assertOk();
        $this->getJson('/api/access/qr')->assertForbidden();
        $amount = 499;
        $this->app->detectEnvironment(fn () => 'production');
        $this->webhook('payment', '1001')->assertOk();
        $this->getJson('/api/access/qr')->assertForbidden();
        $liveMode = true;
        $this->webhook('payment', '1001')->assertOk();
        $this->webhook('payment', '1001')->assertOk();
        $this->assertDatabaseCount('memberships', 1);

        $qr = $this->getJson('/api/access/qr')->assertOk()->json('token');
        $this->postJson('/api/access/toggle', ['qr_token' => $qr])->assertCreated()->assertJsonPath('action', 'checkin');
        $this->postJson('/api/access/toggle', ['qr_token' => $qr])->assertUnprocessable();
        $qr = $this->getJson('/api/access/qr')->assertOk()->json('token');
        $this->postJson('/api/access/toggle', ['qr_token' => $qr])->assertOk()->assertJsonPath('action', 'checkout');

        $status = 'refunded';
        $this->webhook('payment', '1001')->assertOk();
        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => 'refunded']);
        $this->getJson('/api/access/qr')->assertForbidden();
    }

    public function test_recurring_invoices_credit_only_verified_payments_once_and_cancellation_keeps_paid_days(): void
    {
        $this->configureProvider();
        $user = $this->member();
        $plan = $this->plan();
        $this->actingAs($user, 'sanctum');
        $this->getJson('/api/membership-subscription')->assertOk()->assertJsonPath('available', true);
        $reference = '';
        $status = 'pending';
        Http::fake(function (Request $request) use (&$reference, &$status) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/preapproval') {
                $reference = $request['external_reference'];
                $this->assertSame('pending', $request['status']);
                $this->assertSame(30, $request['auto_recurring']['frequency']);
                $this->assertSame('days', $request['auto_recurring']['frequency_type']);

                return Http::response([
                    'id' => 'preapproval123', 'external_reference' => $reference, 'status' => 'pending',
                    'init_point' => 'https://www.mercadopago.com.mx/subscriptions/checkout',
                ]);
            }
            if ($path === '/preapproval/preapproval123') {
                if ($request->method() === 'PUT') {
                    $this->assertSame('canceled', $request['status']);
                }
                return Http::response(['id' => 'preapproval123', 'external_reference' => $reference,
                    'status' => $request->method() === 'PUT' ? 'canceled' : 'authorized']);
            }
            if (str_starts_with($path, '/authorized_payments/')) {
                $id = (int) basename($path);

                return Http::response(['id' => $id, 'preapproval_id' => 'preapproval123',
                    'external_reference' => $reference, 'currency_id' => 'MXN', 'transaction_amount' => '499.00',
                    'payment' => ['id' => 1000 + $id, 'status' => $status]]);
            }

            return Http::response(['id' => (int) basename($path), 'status' => $status, 'transaction_amount' => 499,
                'currency_id' => 'MXN']);
        });

        $subId = $this->postJson('/api/membership-subscription', ['membership_plan_id' => $plan->id])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson('/api/membership-subscription', ['membership_plan_id' => $plan->id])
            ->assertCreated()->assertJsonPath('data.id', $subId);
        Http::assertSentCount(1);
        $this->webhook('subscription_preapproval', 'preapproval123')->assertOk();
        $this->assertSame('authorized', MembershipSubscription::findOrFail($subId)->status);
        $this->webhook('subscription_authorized_payment', '21')->assertOk();
        $this->getJson('/api/access/qr')->assertForbidden();
        $status = 'approved';
        $this->webhook('subscription_authorized_payment', '21')->assertOk();
        $this->webhook('subscription_authorized_payment', '21')->assertOk();
        $this->webhook('subscription_authorized_payment', '22')->assertOk();
        $this->assertDatabaseCount('payments', 2);
        $this->assertDatabaseCount('memberships', 2);
        $terms = $user->memberships()->orderBy('starts_at')->get();
        $this->assertSame($terms[0]->ends_at->addDay()->toDateString(), $terms[1]->starts_at->toDateString());
        $this->getJson('/api/access/qr')->assertOk();

        $other = $this->member();
        $this->actingAs($other, 'sanctum')->deleteJson('/api/membership-subscription/'.$subId)->assertNotFound();
        $this->actingAs($user, 'sanctum')->deleteJson('/api/membership-subscription/'.$subId)
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->getJson('/api/membership-subscription')->assertOk()->assertJsonPath('data', null);
        $this->getJson('/api/access/qr')->assertOk();
    }

    public function test_receiving_a_membership_without_payment_does_not_generate_a_code(): void
    {
        $user = $this->member();
        $user->memberships()->create([
            'membership_plan_id' => $this->plan()->id,
            'starts_at' => today(),
            'ends_at' => today()->addDays(29),
            'status' => 'active',
        ]);
        $this->actingAs($user, 'sanctum')->getJson('/api/access/qr')->assertForbidden()->assertJsonMissingPath('token');
    }

    public function test_activity_upload_accepts_fifty_megabytes_and_rejects_above_the_limit(): void
    {
        $this->actingAs($this->member(), 'sanctum');
        $file = fn (int $size) => UploadedFile::fake()
            ->createWithContent('Activities.csv', 'Date,Calories,Avg HR'."\n".today()->toDateString()." 08:00:00,250,112\n")
            ->size($size);
        $this->post('/api/wearables/import', ['provider' => 'garmin_import', 'file' => $file(51200)], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->post('/api/wearables/import', ['provider' => 'garmin_import', 'file' => $file(51201)], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_readiness_reports_service_unavailable_when_database_is_unreachable(): void
    {
        $this->getJson('/api/health/ready')->assertOk()->assertJsonPath('status', 'ok');
        config(['database.connections.sqlite.database' => storage_path('missing-readiness-'.Str::uuid().'.sqlite')]);
        DB::purge('sqlite');
        $this->getJson('/api/health/ready')->assertServiceUnavailable()->assertJsonPath('status', 'unavailable');
    }

    private function configureProvider(): void
    {
        config(['services.mercadopago.access_token' => 'test-token', 'services.mercadopago.webhook_secret' => 'test-signing-key']);
        Http::preventStrayRequests();
    }

    private function plan(): MembershipPlan
    {
        return MembershipPlan::create(['name' => 'Inicio', 'duration_days' => 30, 'price' => '499.00', 'is_active' => true]);
    }

    private function webhook(string $topic, string $id)
    {
        $timestamp = (string) now()->timestamp;
        $requestId = 'request-'.$id;
        $manifest = 'id:'.$id.';request-id:'.$requestId.';ts:'.$timestamp.';';
        $signature = hash_hmac('sha256', $manifest, 'test-signing-key');

        return $this->postJson('/api/webhooks/mercadopago?data.id='.$id.'&type='.$topic, ['data' => ['id' => $id]], [
            'x-request-id' => $requestId,
            'x-signature' => 'ts='.$timestamp.',v1='.$signature,
        ]);
    }
}
