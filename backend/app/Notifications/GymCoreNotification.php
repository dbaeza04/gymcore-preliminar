<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable; use Illuminate\Notifications\Notification;
class GymCoreNotification extends Notification { use Queueable; public function __construct(private string $type,private array $data){} public function via(object $notifiable): array{return ['database'];} public function toArray(object $notifiable): array{return ['type'=>$this->type]+$this->data;} }
