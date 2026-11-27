<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

final class Audit
{
    public static function admin(array $admin, string $action, string $entity = '', ?int $entityId = null, array $diff = []): void
    {
        self::log('admin', (int)$admin['id'], $action, $entity, $entityId, $diff);
    }

    public static function log(string $actorType, ?int $actorId, string $action, string $entity = '', ?int $entityId = null, array $diff = []): void
    {
        DB::insert('audit_log', [
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'diff' => $diff ? jencode($diff) : null,
            'ip' => client_ip(),
        ]);
    }
}
