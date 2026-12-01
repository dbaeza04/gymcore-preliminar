<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{ClassBooking, ClassSchedule};
use App\Notifications\GymCoreNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClassBookingController extends Controller
{
    public function index()
    {
        $schedules = ClassSchedule::with([
            'groupClass',
            'bookings' => fn ($query) => $query->select('id', 'class_schedule_id', 'spot_number', 'status', 'user_id')
                ->whereIn('status', ['confirmed', 'waitlist']),
        ])->whereHas('groupClass', fn ($query) => $query->where('is_active', true))
            ->where('starts_at', '>', now())->orderBy('starts_at')->get();

        return response()->json(['data' => $schedules]);
    }

    public function book(Request $request, ClassSchedule $schedule)
    {
        abort_unless($request->user()->role === 'client', 403, 'Solo los clientes pueden reservar clases');
        $data = $request->validate(['spot_number' => 'required|integer|min:1']);

        return DB::transaction(function () use ($request, $schedule, $data) {
            $schedule = ClassSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            abort_if($schedule->starts_at->isPast() || !$schedule->groupClass->is_active, 409, 'La clase ya no está disponible');

            $bookings = $schedule->bookings();
            $active = (clone $bookings)->where('user_id', $request->user()->id)
                ->whereIn('status', ['confirmed', 'waitlist'])->exists();
            abort_if($active, 409, 'Ya tienes una reserva para esta clase');

            $confirmed = (clone $bookings)->where('status', 'confirmed');
            if ($confirmed->count() < $schedule->capacity) {
                $spot = $data['spot_number'];
                abort_if($spot > $schedule->capacity, 422, 'Lugar fuera del mapa de salón');
                abort_if($confirmed->where('spot_number', $spot)->exists(), 409, 'Ese lugar ya está reservado');
                $status = 'confirmed';
            } else {
                $spot = max($schedule->capacity, (clone $bookings)->where('status', 'waitlist')->max('spot_number')) + 1;
                $status = 'waitlist';
            }

            $booking = $bookings->create([
                'user_id' => $request->user()->id,
                'spot_number' => $spot,
                'status' => $status,
            ]);

            return response()->json([
                'booking' => $booking,
                'message' => $status === 'waitlist' ? 'Cupo completo: agregado a lista de espera' : 'Lugar reservado',
            ], 201);
        });
    }

    public function cancel(Request $request, ClassBooking $booking)
    {
        $user = $request->user();
        abort_unless($user->role === 'admin' || ($user->role === 'client' && $booking->user_id === $user->id), 403, 'No autorizado');

        return DB::transaction(function () use ($booking) {
            $schedule = ClassSchedule::whereKey($booking->class_schedule_id)->lockForUpdate()->firstOrFail();
            $booking = $schedule->bookings()->whereKey($booking->id)->firstOrFail();

            if ($booking->status !== 'cancelled') {
                abort_if($schedule->starts_at->isPast(), 409, 'La clase ya comenzó');
                $wasConfirmed = $booking->status === 'confirmed';
                $booking->update(['status' => 'cancelled', 'cancelled_at' => now()]);

                if ($wasConfirmed) {
                    $next = $schedule->bookings()->where('status', 'waitlist')->orderBy('id')->first();
                    if ($next) {
                        $next->update(['status' => 'confirmed', 'spot_number' => $booking->spot_number]);
                        $next->user->notify(new GymCoreNotification('waitlist_promoted', [
                            'booking_id' => $next->id,
                            'class_schedule_id' => $schedule->id,
                        ]));
                    }
                }
            }

            return response()->json(['message' => 'Reserva cancelada', 'booking' => $booking]);
        });
    }
}
