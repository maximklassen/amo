<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\Connection;
use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\ParcelRepository;
use App\Services\Reminders;
use App\Support\Validator;

final class NotificationController
{
    public function __construct(
        private readonly Connection $db,
        private readonly Reminders $reminders,
        private readonly ParcelRepository $parcels,
        private readonly Validator $validator,
    ) {
    }

    /** Arten, die der Vorstand wählen kann (gleiche Werte wie die ENUM-Spalte notifications.type) */
    public const TYPES = ['info', 'hinweis', 'zahlung', 'termin', 'dringend'];

    /**
     * POST /api/parcels/{id}/notifications (nur Vorstand): Benachrichtigung an den aktuellen Pächter der Parzelle.
     * Body: { "type": "hinweis", "title": "…", "body": "…" (optional) }
     * 404 = Parzelle unbekannt, 409 = Parzelle hat keinen aktuellen Pächter.
     */
    public function createForParcel(Request $request): Response
    {
        $data = $this->validator->validated($request->body(), [
            'type'  => ['required', 'string', 'in:' . implode(',', self::TYPES)],
            'title' => ['required', 'string', 'max:150'],
            'body'  => ['string', 'max:2000'],
        ]);

        $parcel = $this->parcels->find((int) $request->param('id'));

        if ($parcel === null) {
            throw HttpException::notFound('Parzelle nicht gefunden');
        }

        $tenant = $this->parcels->currentTenants(date('Y-m-d'))[(int) $parcel['id']] ?? null;

        if ($tenant === null) {
            throw HttpException::conflict('no_tenant', 'Diese Parzelle hat keinen aktuellen Pächter');
        }

        $id = $this->db->insert('notifications', [
            'user_id' => $tenant['user_id'],
            'type'    => $data['type'],
            'title'   => $data['title'],
            'body'    => $data['body'],
        ]);

        return Response::success(
            ['id' => (int) $id, 'type' => $data['type'], 'recipient' => $tenant['name']],
            201,
            'Benachrichtigung gesendet',
        );
    }

    public function getNotifications(Request $request): Response
    {
        $userId = $request->attribute('user')['id'];
        $notifications = $this->db->select(
            'SELECT `id`, `type`, `title`, `body`, `link`, `read_at`, `created_at`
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
            'UPDATE notifications SET read_at = :now WHERE id = :id AND user_id = :uid',
            ['now' => date('Y-m-d H:i:s'), 'id' => (int)$request->param('id'), 'uid' => $request->attribute('user')['id']],
        );
        if ($updated === 0) {
            throw HttpException::notFound();
        }
        return Response::success();
    }

    public function readAllNotifications(Request $request): Response
    {
        $this->db->execute(
            'UPDATE notifications SET read_at = :now WHERE user_id = :uid AND read_at IS NULL',
            ['now' => date('Y-m-d H:i:s'), 'uid' => $request->attribute('user')['id']],
        );
        return Response::success();
    }
}
