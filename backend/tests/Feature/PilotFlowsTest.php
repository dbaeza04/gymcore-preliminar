<?php

namespace Tests\Feature;

use App\Mail\PersonalSessionConfirmed;
use App\Models\{Exercise, GroupClass, GymAccessLog, Membership, MembershipPlan, Payment, Product, User};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PilotFlowsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_reception_can_register_activate_renew_and_check_in_a_member(): void
    {
        $this->freezeTime();
        $admin = $this->createUser('admin');
        $plan = MembershipPlan::create(['name' => 'Mensual', 'duration_days' => 30, 'price' => 499]);
        $credentials = ['name' => 'Socio Piloto', 'email' => 'NUEVO@example.test', 'password' => 'clave-piloto-123'];
        $this->actingAs($admin, 'sanctum');

        $member = $this->postJson('/api/admin/users', $credentials + ['role' => 'admin'])
            ->assertCreated()->assertJsonPath('user.role', 'client')->assertJsonPath('user.email', 'nuevo@example.test')
            ->assertJsonMissingPath('user.password')->json('user');
        $this->assertTrue(Hash::check($credentials['password'], User::findOrFail($member['id'])->password));
        $this->postJson('/api/admin/users', $credentials)->assertUnprocessable()->assertJsonValidationErrors('email');

        $membershipUrl = '/api/admin/users/'.$member['id'].'/memberships';
        $access = ['email' => $member['email']];
        $assignment = ['membership_plan_id' => $plan->id, 'expected_membership_id' => null];
        $this->postJson('/api/admin/access/toggle', $access)->assertForbidden();

        $membership = $this->postJson($membershipUrl, $assignment)
            ->assertCreated()->assertJsonPath('membership.plan.id', $plan->id)->json('membership');
        $period = Membership::findOrFail($membership['id']);
        $this->assertSame(today()->toDateString(), $period->starts_at->toDateString());
        $this->assertSame(today()->addDays(29)->toDateString(), $period->ends_at->toDateString());
        $this->postJson($membershipUrl, $assignment)->assertConflict();

        $renewal = $this->postJson($membershipUrl, array_replace($assignment, ['expected_membership_id' => $membership['id']]))
            ->assertCreated()->json('membership');
        $period = Membership::findOrFail($renewal['id']);
        $this->assertSame(today()->addDays(30)->toDateString(), $period->starts_at->toDateString());
        $this->assertSame(today()->addDays(59)->toDateString(), $period->ends_at->toDateString());
        $this->getJson('/api/admin/users?search=nuevo@example.test')
            ->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.current_membership.id', $membership['id'])
            ->assertJsonPath('data.data.0.renewal_base.id', $renewal['id']);
        $this->getJson('/api/dashboard')->assertOk()->assertJsonPath('kpis.active_members', 1);
        $this->postJson('/api/admin/access/toggle', $access)
            ->assertCreated()->assertJsonPath('action', 'checkin')->assertJsonPath('capacity.current', 1);
        $this->postJson('/api/admin/access/toggle', $access)
            ->assertOk()->assertJsonPath('action', 'checkout')->assertJsonPath('capacity.current', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->travel(60)->days();
        $this->postJson('/api/admin/access/toggle', $access)->assertForbidden();
        $this->postJson($membershipUrl, $assignment)->assertCreated();
    }

    public function test_reception_rejects_inactive_plans_and_non_members(): void
    {
        $admin = $this->createUser('admin');
        $member = $this->createUser();
        $plan = MembershipPlan::create(['name' => 'Archivado', 'duration_days' => 1, 'price' => 0, 'is_active' => false]);
        $this->actingAs($admin, 'sanctum');
        $assignment = ['membership_plan_id' => $plan->id, 'expected_membership_id' => null];

        $this->postJson('/api/admin/users/'.$member->id.'/memberships', $assignment)->assertUnprocessable();
        $plan->update(['is_active' => true]);
        $this->postJson('/api/admin/users/'.$admin->id.'/memberships', $assignment)->assertUnprocessable();
        $this->assertDatabaseCount('memberships', 0);
    }

    public function test_members_can_cancel_and_the_next_waitlisted_member_is_promoted(): void
    {
        $member = $this->createUser();
        $waitingMember = $this->createUser();
        $class = GroupClass::create(['name' => 'Spinning', 'capacity' => 1]);
        $schedule = $class->schedules()->create(['starts_at' => now()->addDay(), 'capacity' => 1]);
        $past = $class->schedules()->create(['starts_at' => now()->subHour(), 'capacity' => 1]);
        $this->actingAs($member, 'sanctum');
        $this->getJson('/api/classes/schedules')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.group_class.name', 'Spinning');
        $this->postJson('/api/classes/schedules/'.$past->id.'/book', ['spot_number' => 1])->assertConflict();

        $book = '/api/classes/schedules/'.$schedule->id.'/book';
        $first = $this->postJson($book, ['spot_number' => 1])
            ->assertCreated()->assertJsonPath('booking.status', 'confirmed')->json('booking.id');
        $this->postJson($book, ['spot_number' => 1])->assertConflict();

        $cancel = '/api/class-bookings/'.$first.'/cancel';
        $this->actingAs($waitingMember, 'sanctum');
        $this->postJson($cancel)->assertForbidden();
        $second = $this->postJson($book, ['spot_number' => 1])
            ->assertCreated()->assertJsonPath('booking.status', 'waitlist')->json('booking.id');

        $this->actingAs($member, 'sanctum');
        $this->postJson($cancel)->assertOk()->assertJsonPath('booking.status', 'cancelled');
        $this->postJson($cancel)->assertOk();
        $this->assertDatabaseHas('class_bookings', ['id' => $second, 'status' => 'confirmed', 'spot_number' => 1]);
        $this->assertSame(1, $waitingMember->notifications()->count());
    }

    public function test_coach_can_assign_a_routine_but_cannot_use_reception_endpoints(): void
    {
        $coach = $this->createUser('trainer', ['coach_approval_status' => 'approved']);
        $pendingCoach = $this->createUser('trainer', ['coach_approval_status' => 'pending']);
        $member = $this->createUser();
        $other = $this->createUser();
        $exercise = Exercise::create(['name' => 'Press de pecho', 'muscle_group' => 'Pecho']);
        $routine = [
            'client_id' => $member->id, 'name' => 'Rutina del piloto', 'level' => 'beginner', 'days_per_week' => 3,
            'exercises' => [['exercise_id' => $exercise->id, 'sets' => 3, 'reps' => '10', 'rest_seconds' => 60]],
        ];

        $this->actingAs($member, 'sanctum')->postJson('/api/coach/routines', $routine)->assertForbidden();
        $this->actingAs($pendingCoach, 'sanctum')->postJson('/api/coach/routines', $routine)->assertForbidden();
        $this->actingAs($coach, 'sanctum')->getJson('/api/admin/users')->assertForbidden();
        $this->postJson('/api/admin/users')->assertForbidden();
        $this->postJson('/api/admin/users/'.$member->id.'/memberships')->assertForbidden();
        $this->postJson('/api/coach/routines', array_replace($routine, ['client_id' => $coach->id]))->assertUnprocessable();
        $this->postJson('/api/coach/routines', $routine)->assertCreated();

        $this->actingAs($member, 'sanctum')->getJson('/api/my/routines')
            ->assertOk()->assertJsonPath('data.0.name', $routine['name'])
            ->assertJsonPath('data.0.exercises.0.exercise.name', $exercise->name);
        $this->actingAs($other, 'sanctum')->getJson('/api/my/routines')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_sandbox_payment_creates_one_membership_even_when_confirmed_twice(): void
    {
        config(['services.mercadopago.access_token' => null, 'services.mercadopago.sandbox_fallback' => true]);
        $member = $this->createUser();
        $plan = MembershipPlan::create(['name' => 'Mensual', 'duration_days' => 30, 'price' => 499]);
        $this->actingAs($member, 'sanctum');

        $payment = $this->postJson('/api/payments', [
            'kind' => 'membership', 'provider' => 'mercadopago', 'membership_plan_id' => $plan->id,
        ])->assertCreated()->assertJsonPath('sandbox', true)->json('payment.id');

        $confirm = '/api/payments/'.$payment.'/sandbox-confirm';
        $this->postJson($confirm)->assertOk()->assertJsonPath('payment.status', 'paid');
        $this->postJson($confirm)->assertOk()->assertJsonPath('sandbox', true);
        $this->assertDatabaseCount('memberships', 1);
    }

    public function test_inventory_changes_preserve_cents_and_do_not_overwrite_a_concurrent_sale(): void
    {
        $admin = $this->createUser('admin');
        $member = $this->createUser();
        $product = Product::create([
            'name' => 'Producto piloto', 'sku' => 'INV-001', 'stock' => 10, 'price' => '49.00', 'is_active' => true,
        ]);
        $url = '/api/admin/products/'.$product->id;

        $this->actingAs($member, 'sanctum')->putJson($url, ['stock' => 4])->assertForbidden();
        $this->actingAs($admin, 'sanctum')->putJson($url, ['stock' => -1, 'price' => '39.999'])
            ->assertUnprocessable()->assertJsonValidationErrors(['stock', 'price']);

        $this->postJson('/api/admin/pos', [
            'items' => [['product_id' => $product->id, 'quantity' => 2]],
            'payment_method' => 'cash',
        ])->assertCreated();

        $this->putJson($url, ['stock' => 12, 'price' => '59.95', 'expected' => ['stock' => 10, 'price' => '49.00']])
            ->assertConflict();
        $this->assertSame(8, $product->refresh()->stock);
        $this->assertSame('49.00', $product->price);

        $this->putJson($url, ['price' => '59.95', 'expected' => ['price' => '49.00']])
            ->assertOk()->assertJsonPath('product.stock', 8)->assertJsonPath('product.price', '59.95');
        $stockChange = ['stock' => 0, 'expected' => ['stock' => 8]];
        $this->putJson($url, $stockChange)->assertOk()->assertJsonPath('product.stock', 0);
        $this->putJson($url, $stockChange)->assertOk();

        $this->getJson('/api/products')->assertOk()
            ->assertJsonPath('data.0.sku', 'INV-001')
            ->assertJsonPath('data.0.price', '59.95')
            ->assertJsonPath('data.0.stock', 0);
    }

    public function test_admin_can_compare_calendar_periods_without_mixing_payments_from_other_periods(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00'));
        $admin = $this->createUser('admin');
        $member = $this->createUser();
        $plan = MembershipPlan::create(['name' => 'Piloto', 'duration_days' => 30, 'price' => 400]);
        foreach ([['2026-11-24', '2026-12-02'], ['2026-12-07', '2026-12-31']] as [$start, $end]) {
            $member->memberships()->create(['membership_plan_id' => $plan->id, 'status' => 'active', 'starts_at' => $start, 'ends_at' => $end]);
        }
        foreach ([
            ['2026-12-02 09:04', '125.50'],
            ['2026-12-01 10:00', '40.00'],
            ['2026-11-30 08:00', '75.00'],
            ['2026-11-01 08:00', '60.00'],
            ['2025-12-02 09:00', '900.00'],
        ] as $index => [$date, $amount]) {
            Payment::create(['user_id' => $member->id, 'provider' => 'cash', 'status' => 'paid',
                'amount' => $amount, 'currency' => 'MXN', 'receipt_number' => 'TEST-'.$index, 'paid_at' => $date]);
            GymAccessLog::create(['user_id' => $member->id, 'checked_in_at' => $date, 'checked_out_at' => Carbon::parse($date)->addHour(), 'method' => 'admin']);
        }
        Payment::create(['user_id' => $member->id, 'provider' => 'mercadopago', 'status' => 'pending',
            'amount' => 900, 'currency' => 'MXN', 'receipt_number' => 'TEST-PENDING', 'paid_at' => now()]);
        $this->actingAs($admin, 'sanctum');

        foreach ([
            ['day', '2026-12-02', '2026-12-02', 125.50, 1, 24],
            ['week', '2026-11-30', '2026-12-06', 240.50, 3, 7],
            ['month', '2026-12-01', '2026-12-31', 165.50, 2, 31],
            ['year', '2026-01-01', '2026-12-31', 300.50, 4, 12],
        ] as [$period, $from, $through, $revenue, $visits, $buckets]) {
            $this->getJson('/api/dashboard?period='.$period)->assertOk()
                ->assertJsonPath('report.from', $from)
                ->assertJsonPath('report.through', $through)
                ->assertJsonPath('report.revenue', $revenue)
                ->assertJsonPath('report.visits', $visits)
                ->assertJsonPath('report.members', 1)
                ->assertJsonCount($buckets, 'report.series');
        }

        $this->getJson('/api/dashboard?period=day')->assertJsonPath('report.expirations', 1)
            ->assertJsonPath('report.series.9.bucket', '09')->assertJsonPath('report.series.9.visits', 1)
            ->assertJsonPath('report.series.9.revenue', 125.50);
        $this->getJson('/api/dashboard?period=month')->assertJsonPath('report.expirations', 2);
        $this->getJson('/api/dashboard?period=decade')->assertUnprocessable()->assertJsonValidationErrors('period');
        $this->actingAs($member, 'sanctum')->getJson('/api/dashboard?period=year')
            ->assertOk()->assertJsonMissingPath('report');
    }

    public function test_coach_and_member_receive_confirmation_only_after_the_session_payment_is_approved(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 12:00'));
        config(['services.mercadopago.access_token' => null, 'services.mercadopago.sandbox_fallback' => true]);
        Mail::fake();

        $member = $this->createUser('client', ['name' => 'Ana López']);
        $coach = $this->createUser('trainer', ['name' => 'Coach de prueba', 'coach_approval_status' => 'approved']);
        $otherCoach = $this->createUser('trainer', ['coach_approval_status' => 'approved']);
        $coach->trainerProfile()->create(['is_approved' => true, 'session_rate' => 350])
            ->availabilities()->create(['weekday' => 4, 'starts_at' => '07:00:00', 'ends_at' => '15:00:00', 'is_available' => true]);

        $booked = $this->actingAs($member, 'sanctum')->postJson('/api/personal-sessions', [
            'trainer_id' => $coach->id, 'starts_at' => '2026-12-03T09:30', 'duration_minutes' => 60, 'provider' => 'mercadopago',
        ])->assertCreated()->assertJsonPath('session.status', 'pending');
        $sessionId = $booked->json('session.id');
        $paymentId = $booked->json('checkout.payment.id');
        $this->assertSame(0, $coach->notifications()->count());
        Mail::assertNothingQueued();

        $confirm = '/api/payments/'.$paymentId.'/sandbox-confirm';
        $this->postJson($confirm)->assertOk()->assertJsonPath('payment.status', 'paid');
        $this->postJson($confirm)->assertOk();
        $this->assertDatabaseHas('personal_sessions', ['id' => $sessionId, 'status' => 'confirmed']);

        $this->actingAs($coach, 'sanctum')->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.data.type', 'personal_session_confirmed')
            ->assertJsonPath('data.0.data.message', 'Ana López ha reservado una clase contigo')
            ->assertJsonPath('data.0.data.session_id', $sessionId);
        $this->actingAs($otherCoach, 'sanctum')->getJson('/api/notifications')->assertOk()->assertJsonCount(0, 'data');

        Mail::assertQueued(PersonalSessionConfirmed::class, 1);
        Mail::assertQueued(PersonalSessionConfirmed::class, function (PersonalSessionConfirmed $mail) use ($member) {
            $this->assertTrue($mail->hasTo($member->email));
            $this->assertSame('Coach de prueba', $mail->coachName);
            $this->assertSame('jueves 3 de diciembre, 09:30', $mail->date);
            $this->assertSame(60, $mail->minutes);

            return true;
        });
        Mail::assertNotQueued(PersonalSessionConfirmed::class, fn (PersonalSessionConfirmed $mail) => !$mail->sandbox);
    }

    public function test_an_administrator_can_assign_and_then_approve_a_coach(): void
    {
        $member = $this->createUser();
        $admin = $this->createUser('admin');
        $url = '/api/admin/users/'.$member->id;

        $this->actingAs($member, 'sanctum')->putJson($url, ['role' => 'trainer'])->assertForbidden();
        $this->actingAs($admin, 'sanctum')->putJson($url, ['role' => 'trainer'])->assertOk()
            ->assertJsonPath('user.role', 'trainer')->assertJsonPath('user.coach_approval_status', 'pending');
        $this->putJson($url, ['coach_approval_status' => 'approved'])->assertOk();
        $this->assertTrue($member->trainerProfile()->firstOrFail()->is_approved);
    }

    private function createUser(string $role = 'client', array $attributes = []): User
    {
        return User::create($attributes + [
            'name' => 'Usuario de prueba',
            'email' => uniqid('piloto-').'@example.test',
            'role' => $role,
            'onboarding_completed' => true,
        ]);
    }
}
