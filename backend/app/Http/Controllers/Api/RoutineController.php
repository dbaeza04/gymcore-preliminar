<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Routine, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RoutineController extends Controller
{
    public function index(Request $request)
    {
        $routines = Routine::query()->where('trainer_id', $request->user()->id)
            ->with('exercises.exercise')
            ->latest('updated_at')->orderByDesc('id')->paginate(30);

        return response()->json(['data' => $routines]);
    }

    public function store(Request $request)
    {
        $routine = $this->save($request, new Routine(['trainer_id' => $request->user()->id]));

        return response()->json(['routine' => $routine], 201);
    }

    public function update(Request $request, Routine $routine)
    {
        abort_unless($routine->trainer_id === $request->user()->id, 403);

        return response()->json(['routine' => $this->save($request, $routine)]);
    }

    private function save(Request $request, Routine $routine): Routine
    {
        $data = $request->validate([
            'client_id' => ['nullable', Rule::exists(User::class, 'id')->where('role', 'client')],
            'name' => 'required|string|max:120',
            'goal' => 'nullable|string|max:100',
            'level' => 'required|in:beginner,intermediate,advanced',
            'days_per_week' => 'required|integer|min:1|max:7',
            'exercises' => 'required|array|min:1',
            'exercises.*.exercise_id' => 'required|exists:exercises,id',
            'exercises.*.sets' => 'required|integer|min:1|max:20',
            'exercises.*.reps' => 'required|string|max:20',
            'exercises.*.suggested_weight_kg' => 'nullable|numeric|min:0|max:99999.99',
            'exercises.*.rest_seconds' => 'required|integer|min:0|max:600',
        ]);
        $items = $data['exercises'];
        unset($data['exercises']);

        return DB::transaction(function () use ($routine, $data, $items) {
            if ($routine->exists) {
                $routine = Routine::whereKey($routine->id)->lockForUpdate()->firstOrFail();
                $routine->exercises()->delete();
            }

            $routine->fill($data)->forceFill(['updated_at' => now()])->save();
            foreach ($items as $index => $item) {
                $routine->exercises()->create($item + ['position' => $index]);
            }

            return $routine->load('exercises.exercise');
        });
    }
}
