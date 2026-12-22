<?php

namespace AhgVersionControl\Listeners;

use AhgVersionControl\Services\FileVersionService;

/**
 * Keeps master file versions when a plugin replaces a master.
 *
 * The replacing plugin (ahgDisplayPlugin's digital object edit) announces the
 * change with two events and never calls this plugin directly:
 *
 *   ahg.digital_object.master_replacing  (notifyUntil, before the old file goes)
 *     parameters: digital_object_id, current_path, user_id
 *     returns ['ok' => true, 'previous' => row] once the outgoing file is kept,
 *     or ['ok' => false, 'error' => message]: the caller must then not remove it.
 *
 *   ahg.digital_object.master_replaced   (notify, after the new file is written)
 *     parameters: digital_object_id, new_path, name, previous, major, note, user_id
 */
class FileReplaceListener
{
    public function onReplacing(\sfEvent $event): bool
    {
        if (!FileVersionService::available()) {
            return false; // not handled: the caller replaces as before
        }
        try {
            $previous = FileVersionService::keepOutgoing(
                (int) $event['digital_object_id'],
                (string) $event['current_path'],
                $event['user_id'] ?? null
            );
            $event->setReturnValue(['ok' => true, 'previous' => $previous]);
        } catch (\Throwable $e) {
            $event->setReturnValue(['ok' => false, 'error' => $e->getMessage()]);
        }

        return true;
    }

    public function onReplaced(\sfEvent $event): void
    {
        if (!FileVersionService::available() || empty($event['previous'])) {
            return;
        }
        try {
            FileVersionService::recordNew(
                (int) $event['digital_object_id'],
                (string) $event['new_path'],
                (string) $event['name'],
                $event['previous'],
                (bool) $event['major'],
                $event['note'] ?? null,
                $event['user_id'] ?? null
            );
        } catch (\Throwable $e) {
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
        }
    }
}
