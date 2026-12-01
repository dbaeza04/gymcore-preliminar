<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Services\MercadoPago;
use App\Services\MembershipSubscriptions;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembershipSubscriptionController extends Controller
{
    public function __construct(private MembershipSubscriptions $subscriptions, private MercadoPago $provider) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'available' => $this->provider->configured(),
            'data' => $this->subscriptions->current($request->user()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['membership_plan_id' => 'required|integer|exists:membership_plans,id']);
        $plan = MembershipPlan::findOrFail($data['membership_plan_id']);

        try {
            return response()->json(['data' => $this->subscriptions->start($request->user(), $plan)], 201);
        } catch (HttpClientException) {
            return response()->json(['message' => 'Mercado Pago no pudo iniciar la renovación. Intenta de nuevo.'], 502);
        }
    }

    public function destroy(Request $request, MembershipSubscription $subscription): JsonResponse
    {
        try {
            return response()->json(['data' => $this->subscriptions->cancel($request->user(), $subscription)]);
        } catch (HttpClientException) {
            return response()->json(['message' => 'Mercado Pago aún no confirmó la cancelación. Intenta de nuevo.'], 502);
        }
    }
}
