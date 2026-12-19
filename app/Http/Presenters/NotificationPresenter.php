<?php

namespace App\Http\Presenters;

use App\Support\LocalTime;
use Illuminate\Notifications\DatabaseNotification;

/** Notifications as the bell and the notifications page show them. */
class NotificationPresenter
{
    /** @return array{id: string, title: string, body: string, when: string, unread: bool} */
    public static function bell(DatabaseNotification $notice): array
    {
        return [
            'id' => $notice->id,
            'title' => $notice->data['title'] ?? '',
            'body' => $notice->data['body'] ?? '',
            'when' => $notice->created_at === null ? '' : LocalTime::ago($notice->created_at),
            'unread' => $notice->read_at === null,
        ];
    }

    /** @return array<string, bool|string> */
    public static function row(DatabaseNotification $notice): array
    {
        $today = $notice->created_at !== null && LocalTime::since($notice->created_at) === 'today';

        return [
            ...self::bell($notice),
            'when' => match (true) {
                $notice->created_at === null => '',
                $today => LocalTime::clock($notice->created_at),
                default => ucfirst(LocalTime::since($notice->created_at)),
            },
            'today' => $today,
            'icon' => match (true) {
                str_starts_with($notice->type, 'reminder.') => 'reminder',
                str_contains($notice->type, 'cancelled') || str_contains($notice->type, 'declined') || str_contains($notice->type, 'returned') => 'stopped',
                str_starts_with($notice->type, 'quotation.') => 'quotation',
                str_starts_with($notice->type, 'site_visit.') => 'site',
                str_starts_with($notice->type, 'visit.') => 'visit',
                default => 'inquiry',
            },
        ];
    }
}
