<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../backend/vendor/autoload.php';

$directory = realpath($argv[1] ?? '');
$database = $directory ? $directory.DIRECTORY_SEPARATOR.'performance.sqlite' : null;
if (!$database || file_exists($database)) {
    throw new RuntimeException('Provide an existing directory without a performance.sqlite database.');
}

touch($database);
$app = require __DIR__.'/../backend/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
config([
    'database.default' => 'sqlite',
    'database.connections.sqlite.url' => null,
    'database.connections.sqlite.database' => $database,
    'hashing.bcrypt.rounds' => 4,
]);
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
DB::statement('PRAGMA journal_mode = WAL');

$fixture = DB::transaction(function () {
    $password = Hash::make(bin2hex(random_bytes(16)));
    $users = [];
    $tokens = [];
    for ($i = 1; $i <= 200; $i++) {
        $user = User::create([
            'name' => 'Socio de prueba '.$i,
            'email' => 'carga'.$i.'@gymcore.test',
            'password' => $password,
            'role' => 'client',
            'onboarding_completed' => true,
        ]);
        $users[] = $user->id;
        $tokens[] = $user->createToken('local-performance', ['*'], now()->addDay())->plainTextToken;
    }

    $trainer = User::create([
        'name' => 'Coach de prueba',
        'email' => 'coach@gymcore.test',
        'password' => $password,
        'role' => 'trainer',
    ]);
    $exercises = [];
    foreach (['Sentadilla', 'Peso muerto', 'Remo', 'Press' ] as $name) {
        $exercises[] = DB::table('exercises')->insertGetId(['name' => $name, 'muscle_group' => 'General']);
    }
    foreach ($users as $userId) {
        $routine = DB::table('routines')->insertGetId([
            'client_id' => $userId, 'trainer_id' => $trainer->id, 'name' => 'Rutina de prueba', 'updated_at' => now(),
        ]);
        foreach ($exercises as $position => $exercise) {
            DB::table('routine_exercises')->insert(['routine_id' => $routine, 'exercise_id' => $exercises[0], 'position' => $position]);
        }
    }
    for ($offset = 0; $offset < 10000; $offset += 100) {
        $access = [];
        $workouts = [];
        for ($i = $offset; $i < $offset + 100; $i++) {
            $date = now()->subDays(intdiv($i, 200) + 1)->subMinutes($i % 200);
            $userId = $users[$i % 200];
            $access[] = [
                'user_id' => $userId,
                'checked_in_at' => $date->toDateTimeString(),
                'checked_out_at' => $date->copy()->addHour()->toDateTimeString(),
                'method' => 'admin',
            ];
            $workouts[] = ['user_id' => $userId, 'completed_at' => $date->toDateTimeString(), 'duration_seconds' => 3600];
        }

        DB::table('gym_access_logs')->insert($access);
        DB::table('workout_logs')->insert($workouts);
    }

    return [
        'tokens' => $tokens,
        'exercise_id' => $exercises[0],
        'attendance_records' => DB::table('gym_access_logs')->count(),
        'workout_records' => DB::table('workout_logs')->count(),
    ];
});
file_put_contents($directory.DIRECTORY_SEPARATOR.'fixture.json', json_encode($fixture, JSON_THROW_ON_ERROR));
