<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Machine, MembershipPlan, Product};
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function products()
    {
        return response()->json(['data' => Product::orderBy('name')->get()]);
    }

    public function updatePlan(Request $request, MembershipPlan $plan)
    {
        $plan->update($request->validate([
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string',
            'duration_days' => 'sometimes|required|integer|min:1|max:36500',
            'price' => 'sometimes|required|numeric|min:0|max:99999999.99|decimal:0,2',
            'benefits' => 'sometimes|nullable|array',
            'benefits.*' => 'string|max:200',
            'is_active' => 'sometimes|boolean',
        ]));

        return response()->json(['plan' => $plan]);
    }

    public function archivePlan(MembershipPlan $plan)
    {
        $plan->update(['is_active' => false]);

        return response()->json(['plan' => $plan]);
    }

    public function archiveProduct(Product $product)
    {
        $product->update(['is_active' => false]);

        return response()->json(['product' => $product]);
    }

    public function archiveMachine(Machine $machine)
    {
        $machine->forceFill(['archived_at' => $machine->archived_at ?? now()])->save();

        return response()->json(['machine' => $machine]);
    }

    public function restoreMachine(Machine $machine)
    {
        $machine->forceFill(['archived_at' => null])->save();

        return response()->json(['machine' => $machine]);
    }
}
