<?php

namespace App\Services;

use App\Mail\PersonalSessionConfirmed;
use App\Models\PersonalSession;
use App\Notifications\GymCoreNotification;
use Illuminate\Support\Facades\{DB, Mail};
use Throwable;

class SessionConfirmation
{
    public function notify(PersonalSession $session, bool $sandbox): void
    {
        $session->loadMissing('trainer:id,name', 'client:id,name,email');
        $trainer = $session->trainer;
        $client = $session->client;
        $message = $client->name.' ha reservado una clase contigo';
        $date = $session->starts_at->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('dddd D [de] MMMM, HH:mm');

        $trainer->notify(new GymCoreNotification('personal_session_confirmed', [
            'message' => $message,
            'session_id' => $session->id,
            'starts_at' => $session->starts_at->toIso8601String(),
        ]));

        $mail = new PersonalSessionConfirmed($client->name, $trainer->name, $date, $session->duration_minutes, $sandbox);
        $queueDatabase = config('queue.connections.database.connection') ?: config('database.default');
        if (config('queue.default') === 'database' && $queueDatabase === config('database.default')) {
            Mail::to($client->email)->queue($mail->beforeCommit());

            return;
        }

        DB::afterCommit(static function () use ($client, $mail) {
            try {
                Mail::to($client->email)->queue($mail);
            } catch (Throwable $error) {
                report($error);
            }
        });
    }
}
