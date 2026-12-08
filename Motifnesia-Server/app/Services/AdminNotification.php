<?php

namespace App\Services;

use App\Models\Notification;
use App\Models\User;

class AdminNotification
{
    public const ALL = ['owner', 'kasir', 'gudang', 'finance'];

    public static function send(
        string $type,
        string $title,
        string $message,
        string $link,
        array $roles,
        string $priority = 'normal',
        array $data = [],
    ): void {
        $recipients = User::where('role', 'admin')->where(function ($query) use ($roles) {
            $query->whereIn('admin_role', $roles);
            if (in_array('owner', $roles, true)) {
                $query->orWhereNull('admin_role');
            }
        });

        foreach ($recipients->select('id')->cursor() as $recipient) {
            Notification::create([
                'user_id' => $recipient->id,
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'link' => $link,
                'priority' => $priority,
                'data' => $data ?: null,
            ]);
        }
    }
}
