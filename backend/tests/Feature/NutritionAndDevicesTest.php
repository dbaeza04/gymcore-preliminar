<?php

namespace Tests\Feature;

use App\Models\{User, WearableConnection};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Artisan, Crypt, DB, Http};
use Tests\TestCase;
use ZipArchive;

class NutritionAndDevicesTest extends TestCase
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

    public function test_coach_assigns_and_edits_a_plan_visible_only_to_the_selected_member(): void
    {
        $coach = $this->createUser('trainer');
        $otherCoach = $this->createUser('trainer');
        $member = $this->createUser('client');
        $otherMember = $this->createUser('client');
        $data = [
            'client_id' => $member->id, 'name' => 'Plan del piloto', 'daily_calories' => 2000,
            'protein_g' => 115, 'carbs_g' => 225, 'fats_g' => 55, 'hydration_ml' => 2000,
            'supplement_notes' => 'Notas ficticias',
            'meals' => [
                ['name' => 'Desayuno', 'description' => 'Comida de ejemplo', 'meal_time' => '08:30', 'calories' => 450,
                    'protein_g' => 20, 'carbs_g' => 40, 'fats_g' => 8],
            ],
        ];

        $this->actingAs($member, 'sanctum')->postJson('/api/coach/nutrition', $data)->assertForbidden();
        $this->actingAs($coach, 'sanctum')->postJson('/api/coach/nutrition', array_replace($data, ['client_id' => $otherCoach->id]))
            ->assertUnprocessable()->assertJsonValidationErrors('client_id');
        $planId = $this->postJson('/api/coach/nutrition', $data)->assertCreated()
            ->assertJsonPath('plan.client.id', $member->id)->assertJsonPath('plan.meals.0.meal_time', '08:30')
            ->json('plan.id');
        $this->getJson('/api/coach/nutrition')->assertOk()->assertJsonPath('data.data.0.id', $planId);

        $this->actingAs($otherCoach, 'sanctum')->getJson('/api/coach/nutrition')->assertOk()->assertJsonCount(0, 'data.data');
        $this->putJson('/api/coach/nutrition/'.$planId, $data)->assertForbidden();

        $this->actingAs($coach, 'sanctum');
        $data['meals'][0]['meal_time'] = '09:00';
        $this->putJson('/api/coach/nutrition/'.$planId, $data)->assertOk()->assertJsonCount(1, 'plan.meals');

        $this->actingAs($member, 'sanctum')->getJson('/api/my/nutrition')->assertOk()->assertJsonPath('data.0.meals.0.meal_time', '09:00');
        $this->actingAs($otherMember, 'sanctum')->getJson('/api/my/nutrition')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_imports_real_file_formats_without_duplicates_and_keeps_activity_private(): void
    {
        $member = $this->createUser('client');
        $other = $this->createUser('client');
        $coach = $this->createUser('trainer');
        $date = today()->toDateString();

        $csv = fn () => UploadedFile::fake()->createWithContent('Activities.csv', "Date,Calories,Avg HR\n{$date} 10:00:00,300,142\n");
        $this->actingAs($member, 'sanctum');
        $this->post('/api/wearables/import', ['provider' => 'garmin_import', 'file' => $csv()], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('days', 1);
        $this->post('/api/wearables/import', ['provider' => 'garmin_import', 'file' => $csv()], ['Accept' => 'application/json'])
            ->assertCreated();
        $this->assertDatabaseCount('wearable_metrics', 1);

        $this->post('/api/wearables/import', ['provider' => 'google_fit_import', 'file' => $this->zipFile(
            'takeout.zip', "Takeout/Fit/Daily activity metrics/{$date}.csv", "Start time,Step count\n08:00,1100\n",
        )], ['Accept' => 'application/json'])->assertCreated();

        $xml = <<<XML
<?xml version="1.0"?>
<!DOCTYPE HealthData [<!ELEMENT HealthData (Record*)>]>
<HealthData>
  <Record type="HKQuantityTypeIdentifierStepCount" unit="count" sourceName="Apple Watch" startDate="{$date} 07:05:00 -0600" value="2400"/>
  <Record type="HKQuantityTypeIdentifierStepCount" unit="count" sourceName="iPhone" startDate="{$date} 07:05:00 -0600" value="1000"/>
  <Record type="HKQuantityTypeIdentifierHeartRate" unit="count/min" device="model:Watch" startDate="{$date} 07:05:00 -0600" value="75"/>
</HealthData>
XML;
        $this->post('/api/wearables/import', ['provider' => 'apple_watch', 'file' => $this->zipFile(
            'export.zip', 'apple_health_export/export.xml', $xml,
        )], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/api/wearables')->assertOk()->assertJsonCount(3, 'data')
            ->assertJsonFragment(['steps' => 2400, 'heart_rate' => 75])
            ->assertJsonFragment(['steps' => 1100])
            ->assertJsonFragment(['calories' => 300, 'heart_rate' => 142]);
        $this->assertDatabaseCount('wearable_metrics', 3);

        $this->actingAs($coach, 'sanctum')->getJson('/api/wearables')->assertForbidden();
        $this->actingAs($other, 'sanctum')->getJson('/api/wearables')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson('/api/wearables/apple_watch')->assertOk();
        $this->assertDatabaseCount('wearable_metrics', 3);

        $this->actingAs($member, 'sanctum')->deleteJson('/api/wearables/apple_watch')->assertOk();
        $this->assertDatabaseCount('wearable_metrics', 2);
    }

    public function test_google_health_authorization_is_scoped_to_the_member_and_syncs_steps(): void
    {
        config([
            'services.google_health.client_id' => 'gymcore-test',
            'services.google_health.client_secret' => 'test-secret',
            'services.google_health.redirect_uri' => 'http://localhost/wearables/google-health/callback',
        ]);
        $tokenCalls = 0;
        $scope = 'https://www.googleapis.com/auth/googlehealth.activity_and_fitness.readonly';
        $date = today();
        Http::preventStrayRequests();
        Http::fake([
            'https://oauth2.googleapis.com/token' => function ($request) use (&$tokenCalls, $scope) {
                $tokenCalls++;
                if ($request['grant_type'] === 'authorization_code') {
                    $this->assertSame(64, strlen($request['code_verifier']));
                    return Http::response(['access_token' => 'temporary-google-access', 'refresh_token' => 'google-refresh-value', 'scope' => $scope]);
                }

                $this->assertSame('google-refresh-value', $request['refresh_token']);
                return Http::response(['access_token' => 'temporary-google-access']);
            },
            'https://health.googleapis.com/v4/users/me/identity' => Http::response(['name' => 'users/me']),
            'https://health.googleapis.com/v4/users/me/dataTypes/steps/dataPoints:dailyRollUp' => Http::response([
                'rollupDataPoints' => [[
                    'civilStartTime' => ['date' => ['year' => $date->year, 'month' => $date->month, 'day' => $date->day]],
                    'steps' => ['countSum' => '9876'],
                ]],
            ]),
            'https://oauth2.googleapis.com/revoke' => Http::response(null, 200),
        ]);

        $member = $this->createUser('client');
        $other = $this->createUser('client');
        $this->actingAs($member, 'sanctum');
        $url = $this->postJson('/api/wearables/google-health/authorize')->assertOk()->json('url');
        parse_str(parse_url($url, PHP_URL_QUERY), $consent);
        $this->assertSame('S256', $consent['code_challenge_method']);
        $this->assertSame($scope, $consent['scope']);

        $completion = ['state' => $consent['state'], 'code' => 'synthetic-code'];
        $this->actingAs($other, 'sanctum')->postJson('/api/wearables/google-health/complete', $completion)->assertUnprocessable();
        $this->assertSame(0, $tokenCalls);
        $this->actingAs($member, 'sanctum')->postJson('/api/wearables/google-health/complete', $completion)->assertOk();
        $this->postJson('/api/wearables/google-health/complete', $completion)->assertUnprocessable();

        $ciphertext = WearableConnection::firstOrFail()->getRawOriginal('refresh_token');
        $this->assertNotSame('google-refresh-value', $ciphertext);
        $this->assertSame('google-refresh-value', Crypt::decryptString($ciphertext));
        $this->postJson('/api/wearables/google-health/sync')->assertOk()->assertJsonPath('days', 1);
        $this->getJson('/api/wearables')->assertOk()->assertJsonPath('data.0.metrics.0.steps', 9876)
            ->assertJsonMissingPath('data.0.refresh_token');
        $this->deleteJson('/api/wearables/google_health')->assertOk();
        $this->assertDatabaseCount('wearable_connections', 0);
        $this->assertDatabaseCount('wearable_metrics', 0);
    }

    private function createUser(string $role): User
    {
        return User::create([
            'name' => 'Usuario piloto', 'email' => uniqid('piloto-').'@example.test',
            'role' => $role, 'coach_approval_status' => $role === 'trainer' ? 'approved' : 'not_applicable',
            'onboarding_completed' => true,
        ]);
    }

    private function zipFile(string $filename, string $entry, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'gymcore-device-');
        try {
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
            $zip->addFromString($entry, $content);
            $zip->close();

            return UploadedFile::fake()->createWithContent($filename, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
