<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Services\Reminders;

final class NotificationController
{
    public function __construct(
        private readonly Connection $db,
        private readonly Reminders $reminders,
    ) {
    }

    public function getNotifications(Request $request): Response
    {
        $userId = $request->attribute('user')['id'];
        $notifications = $this->db->select(
            'SELECT `id`, `title`, `body`, `link`, `read_at`, `created_at`
            FROM notifications WHERE `user_id` = :uid
            ORDER BY `created_at` DESC LIMIT 50',
            ['uid' => $userId]);

        return Response::success([
            'reminders' => $this->reminders->forUser($userId),
            'notifications' => $notifications,
        ]);
    }

    public function readNotification(Request $request): Response
    {
        $updated = $this->db->execute(
            'UPDATE notifications SET read_at = NOW() WHERE id = :id AND user_id = :uid',
            ['id' => (int)$request->param('id'), 'uid' => $request->attribute('user')['id']],
        );
        if ($updated === 0) {
            throw HttpException::notFound();
        }
        return Response::success();
    }

    public function readAllNotifications(Request $request): Response
    {
        $this->db->execute(
            'UPDATE notifications SET read_at = NOW() WHERE user_id = :uid AND read_at IS NULL',
            ['uid' => $request->attribute('user')['id']],
        );
        return Response::success();
    }
}
