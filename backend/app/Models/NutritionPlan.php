<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
class NutritionPlan extends Model
{
    use HasFactory;
    protected $guarded = [];
    protected $fillable = ['trainer_id', 'client_id', 'name', 'daily_calories', 'protein_g', 'carbs_g', 'fats_g', 'hydration_ml', 'supplement_notes'];
    public function meals(){return $this->hasMany(NutritionMeal::class);}
    public function client(){return $this->belongsTo(User::class,'client_id');}
}
