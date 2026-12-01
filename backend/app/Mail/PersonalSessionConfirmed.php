<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\{Content, Envelope};

class PersonalSessionConfirmed extends Mailable
{
    use Queueable;

    public $tries = 3;
    public $backoff = 60;

    public function __construct(
        public string $memberName,
        public string $coachName,
        public string $date,
        public int $minutes,
        public bool $sandbox,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->sandbox
            ? 'GymCore · Confirmación de sesión de prueba'
            : 'GymCore · Tu sesión con '.$this->coachName.' está confirmada');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.personal-session-confirmed');
    }
}
