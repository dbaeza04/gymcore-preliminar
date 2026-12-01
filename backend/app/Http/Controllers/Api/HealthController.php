<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PreWorkoutCheckin;
use App\Notifications\GymCoreNotification;
use App\Services\CoachingAccess;
use Illuminate\Http\Request;

class HealthController extends Controller
{
    public function store(Request $request)
    {
        $member = $request->user();
        abort_unless($member->role === 'client', 403);
        $data = $request->validate([
            'state' => 'required|in:energetic,tired,pain',
            'pain_zones' => 'required_if:state,pain|nullable|array',
            'pain_zones.*' => 'string|distinct|in:neck,shoulders,chest,lower_back,arms,knees,legs',
            'pain_intensity' => 'nullable|integer|min:0|max:10',
            'notes' => 'nullable|string|max:1000',
        ]);
        $hasPain = $data['state'] === 'pain';
        $data['pain_zones'] = $hasPain ? $data['pain_zones'] : [];
        $data['pain_intensity'] = $hasPain ? ($data['pain_intensity'] ?? 0) : 0;
        $checkin = PreWorkoutCheckin::create($data + ['user_id' => $member->id, 'reported_at' => now()]);

        if ($hasPain) {
            foreach (CoachingAccess::coaches($member)->get() as $coach) {
                $coach->notify(new GymCoreNotification('pain_alert', [
                    'client_id' => $member->id,
                    'client_name' => $member->name,
                    'zones' => $checkin->pain_zones,
                    'intensity' => $checkin->pain_intensity,
                ]));
            }
        }

        return response()->json(['checkin' => $checkin], 201);
    }
}
