<?php

namespace Tests\Feature;

use App\Models\{Exercise, MembershipPlan, User};
use Illuminate\Support\Facades\{Artisan, Auth, DB, Hash};
use Tests\TestCase;

class RequirementsTest extends TestCase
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

    public function test_register_creates_a_member_with_password_hash_and_tokens_expire_after_24_hours(): void
    {
        $this->freezeTime();
        $data = [
            'name' => 'Socio de prueba', 'email' => 'NUEVO@example.test', 'password' => 'sociedad-prueba-27',
            'password_confirmation' => 'sociedad-prueba-27', 'role' => 'admin',
        ];
        $this->postJson('/api/auth/register', array_replace($data, ['password_confirmation' => 'otra']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $registered = $this->postJson('/api/auth/register', $data)->assertCreated()
            ->assertJsonPath('user.role', 'client')->assertJsonPath('user.email', 'nuevo@example.test')
            ->assertJsonMissingPath('user.password');
        $user = User::findOrFail($registered->json('user.id'));
        $this->assertTrue(Hash::check($data['password'], $user->password));
        $this->postJson('/api/auth/register', $data)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/auth/login', ['email' => $data['email'], 'password' => 'incorrecta'])->assertUnprocessable();
        $token = $this->postJson('/api/auth/login', ['email' => $data['email'], 'password' => $data['password']])
            ->assertOk()->json('token');
        $this->assertSame(1440, (int) config('sanctum.expiration'));

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertOk();
        $this->travel(24)->hours();
        $this->travel(1)->minute();
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_admin_catalogs_create_read_edit_and_archive_without_losing_referenced_data(): void
    {
        $admin = $this->member('admin');
        $member = $this->member();
        $this->actingAs($member, 'sanctum')->getJson('/api/admin/products')->assertForbidden();
        $this->actingAs($admin, 'sanctum');

        $p = '/api/admin/products';
        $productId = $this->postJson($p, [
            'name' => 'Producto de prueba', 'sku' => 'PRB-01', 'price' => 39.90, 'stock' => 3, 'min_stock' => 1,
        ])->assertCreated()->json('product.id');
        $this->getJson($p)->assertJsonPath('data.0.id', $productId);
        $this->putJson($p.'/'.$productId, ['sku' => 'PRB-02', 'price' => '59.95'])->assertOk()->assertJsonPath('product.sku', 'PRB-02');
        $this->postJson('/api/admin/pos', ['items' => [['product_id' => $productId, 'quantity' => 1]], 'payment_method' => 'cash'])
            ->assertCreated();
        $this->deleteJson($p.'/'.$productId)->assertOk()->assertJsonPath('product.is_active', false);
        $this->getJson('/api/products')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('sale_items', ['product_id' => $productId]);

        $p = '/api/admin/membership-plans';
        $planId = $this->postJson($p, ['name' => 'Mensual', 'duration_days' => 30, 'price' => 300])->assertCreated()->json('plan.id');
        $this->getJson($p)->assertJsonPath('data.0.id', $planId);
        $this->putJson($p.'/'.$planId, ['description' => 'Descripción revisada'])->assertOk()->assertJsonPath('plan.description', 'Descripción revisada');
        $this->postJson('/api/admin/users/'.$member->id.'/memberships', ['membership_plan_id' => $planId, 'expected_membership_id' => null])
            ->assertCreated();
        $this->deleteJson($p.'/'.$planId)->assertOk()->assertJsonPath('plan.is_active', false);
        $this->getJson('/api/membership-plans')->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('memberships', ['user_id' => $member->id, 'membership_plan_id' => $planId]);

        $p = '/api/admin/machines';
        $machineId = $this->postJson($p, ['name' => 'Remo', 'category' => 'Cardio', 'status' => 'operational'])
            ->assertCreated()->json('machine.id');
        $this->getJson($p)->assertJsonPath('data.0.id', $machineId);
        $this->putJson($p.'/'.$machineId, ['next_maintenance_at' => today()->addWeek()->toDateString(), 'serial_number' => 'REM-01'])
            ->assertOk()->assertJsonPath('machine.serial_number', 'REM-01');
        $this->postJson($p.'/'.$machineId.'/maintenance', ['description' => 'Revisión de prueba'])->assertCreated();
        $this->deleteJson($p.'/'.$machineId)->assertOk();
        $this->getJson($p)->assertJsonCount(0, 'data');
        $this->getJson($p.'?include_archived=1')->assertJsonPath('data.0.maintenance_logs.0.description', 'Revisión de prueba');
        $this->postJson($p.'/'.$machineId.'/restore')->assertOk();
        $this->getJson($p)->assertJsonPath('data.0.id', $machineId);
    }

    public function test_account_and_membership_states_block_access_and_preserve_renewed_days(): void
    {
        $this->freezeTime();
        $admin = $this->member('admin');
        $member = $this->member();
        $plan = MembershipPlan::create(['name' => 'Mensual', 'duration_days' => 30, 'price' => 300]);
        $this->actingAs($admin, 'sanctum');

        $base = '/api/admin/users/'.$member->id;
        $payload = ['membership_plan_id' => $plan->id, 'expected_membership_id' => null];
        $term = $this->postJson($base.'/memberships', $payload)->assertCreated()->json('membership.id');
        $next = $this->postJson($base.'/memberships', array_replace($payload, ['expected_membership_id' => $term]))
            ->assertCreated()->json('membership.id');
        $originalEnd = $member->memberships()->findOrFail($term)->ends_at;
        $originalNext = $member->memberships()->findOrFail($next)->starts_at;

        $this->putJson($base.'/memberships/'.$term, ['status' => 'frozen'])->assertOk()->assertJsonPath('membership.status', 'frozen');
        $this->postJson('/api/admin/access/toggle', ['email' => $member->email])->assertForbidden();
        $this->travel(4)->days();
        $this->putJson($base.'/memberships/'.$term, ['status' => 'active'])->assertOk();
        $this->assertSame($originalEnd->addDays(4)->toDateString(), $member->memberships()->findOrFail($term)->ends_at->toDateString());
        $this->assertSame($originalNext->addDays(4)->toDateString(), $member->memberships()->findOrFail($next)->starts_at->toDateString());

        $member->createToken('gymcore');
        $this->putJson($base.'/access-state', ['active' => false])->assertOk();
        $this->assertSame(0, $member->tokens()->count());
        $this->postJson('/api/admin/access/toggle', ['email' => $member->email])->assertForbidden();
        $this->putJson($base.'/access-state', ['active' => true])->assertOk();
        $this->postJson('/api/admin/access/toggle', ['email' => $member->email])->assertCreated();
    }

    public function test_coach_can_edit_a_routine_and_only_assigned_coach_reads_health_report(): void
    {
        $member = $this->member();
        $coach = $this->member('trainer');
        $otherCoach = $this->member('trainer');
        $member->update(['previous_injuries' => ['Rodilla']]);
        $exercise = Exercise::create(['name' => 'Trabajo de prueba', 'muscle_group' => 'Piernas']);
        $payload = ['client_id' => $member->id, 'name' => 'Rutina inicial', 'level' => 'beginner', 'days_per_week' => 3,
            'exercises' => [['exercise_id' => $exercise->id, 'sets' => 3, 'reps' => '10', 'rest_seconds' => 45]]];

        $routineId = $this->actingAs($coach, 'sanctum')->postJson('/api/coach/routines', $payload)
            ->assertCreated()->json('routine.id');
        $payload['name'] = 'Rutina actualizada';
        $this->actingAs($otherCoach, 'sanctum')->putJson('/api/coach/routines/'.$routineId, $payload)->assertForbidden();
        $this->actingAs($coach, 'sanctum')->putJson('/api/coach/routines/'.$routineId, $payload)->assertOk();
        $this->getJson('/api/coach/routines')->assertJsonPath('data.data.0.name', 'Rutina actualizada');

        $this->actingAs($member, 'sanctum')->getJson('/api/my/routines')->assertJsonPath('data.0.name', 'Rutina actualizada');
        $this->postJson('/api/health/pre-workout', ['state' => 'pain', 'pain_zones' => ['knees'], 'pain_intensity' => 4])->assertCreated();
        $this->actingAs($coach, 'sanctum')->getJson('/api/coach/clients')
            ->assertOk()->assertJsonPath('data.data.0.checkins.0.state', 'pain')->assertJsonPath('data.data.0.previous_injuries.0', 'Rodilla');
        $this->assertSame(1, $coach->notifications()->count());
        $this->actingAs($otherCoach, 'sanctum')->getJson('/api/coach/clients')
            ->assertOk()->assertJsonMissingPath('data.data.0.previous_injuries')->assertJsonCount(0, 'data.data.0.checkins');
        $this->assertSame(0, $otherCoach->notifications()->count());
    }

    private function member(string $role = 'client'): User
    {
        return User::create([
            'name' => 'Perfil de prueba', 'email' => uniqid('piloto-').'@example.test', 'role' => $role,
            'coach_approval_status' => $role === 'trainer' ? 'approved' : 'not_applicable',
            'onboarding_completed' => true,
        ]);
    }
}
