<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class NutritionMeal extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['nutrition_plan_id', 'name', 'meal_time', 'description', 'calories', 'protein_g', 'carbs_g', 'fats_g'];
    public function plan(){return $this->belongsTo(NutritionPlan::class,'nutrition_plan_id');}
}
