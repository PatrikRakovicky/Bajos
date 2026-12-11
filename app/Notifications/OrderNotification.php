<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class OrderNotification extends Notification
{
    public function __construct(
        public string $kind,
        public string $type,
        public int $orderId,
        public string $title,
        public string $body,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'type' => $this->type,
            'order_id' => $this->orderId,
            'title' => $this->title,
            'body' => $this->body,
        ];
    }
}
