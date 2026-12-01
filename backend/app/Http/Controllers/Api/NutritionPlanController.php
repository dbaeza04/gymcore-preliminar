<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NutritionPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class NutritionPlanController extends Controller
{
    public function index(Request $request)
    {
        $plans = NutritionPlan::query()
            ->where('trainer_id', $request->user()->id)
            ->with('client:id,name,email', 'meals')
            ->latest('updated_at')
            ->orderByDesc('id')
            ->paginate(15);

        return response()->json(['data' => $plans]);
    }

    public function store(Request $request)
    {
        $data = $this->validatedPlan($request);
        $plan = DB::transaction(function () use ($request, $data) {
            $plan = NutritionPlan::create($data['plan'] + ['trainer_id' => $request->user()->id]);
            $plan->meals()->createMany($data['meals']);

            return $plan;
        });

        return response()->json(['plan' => $plan->load('client:id,name,email', 'meals')], 201);
    }

    public function update(Request $request, NutritionPlan $nutritionPlan)
    {
        abort_unless($nutritionPlan->trainer_id === $request->user()->id, 403);
        $data = $this->validatedPlan($request);

        $plan = DB::transaction(function () use ($nutritionPlan, $data) {
            $plan = NutritionPlan::whereKey($nutritionPlan->id)->lockForUpdate()->firstOrFail();
            $plan->forceFill($data['plan'] + ['updated_at' => now()])->save();
            $plan->meals()->delete();
            $plan->meals()->createMany($data['meals']);

            return $plan;
        });

        return response()->json(['plan' => $plan->load('client:id,name,email', 'meals')]);
    }

    private function validatedPlan(Request $request): array
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'client')],
            'name' => 'required|string|max:150',
            'daily_calories' => 'required|integer|min:500|max:10000',
            'protein_g' => 'required|numeric|min:0|max:10000',
            'carbs_g' => 'required|numeric|min:0|max:10000',
            'fats_g' => 'required|numeric|min:0|max:10000',
            'hydration_ml' => 'required|integer|min:0|max:20000',
            'supplement_notes' => 'nullable|string|max:2500',
            'meals' => 'required|array|min:1|max:20',
            'meals.*' => 'required|array:name,meal_time,description,calories,protein_g,carbs_g,fats_g',
            'meals.*.name' => 'required|string|max:150',
            'meals.*.meal_time' => 'nullable|date_format:H:i',
            'meals.*.description' => 'nullable|string|max:2500',
            'meals.*.calories' => 'required|integer|min:0|max:10000',
            'meals.*.protein_g' => 'required|numeric|min:0|max:10000',
            'meals.*.carbs_g' => 'required|numeric|min:0|max:10000',
            'meals.*.fats_g' => 'required|numeric|min:0|max:10000',
        ], [], [
            'client_id' => 'alumno',
            'name' => 'nombre del plan',
            'daily_calories' => 'calorías diarias',
            'meals.*.name' => 'nombre de la comida',
            'meals.*.meal_time' => 'horario de la comida',
        ]);
        $meals = $data['meals'];
        unset($data['meals']);

        return ['plan' => $data + ['supplement_notes' => null], 'meals' => $meals];
    }
}
