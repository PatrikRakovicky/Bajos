<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class AccountNotification extends Notification
{
    public function __construct(
        public string $kind,
        public string $title,
        public string $body,
        public ?string $href = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'type' => 'Účet',
            'title' => $this->title,
            'body' => $this->body,
            'href' => $this->href,
        ];
    }
}
