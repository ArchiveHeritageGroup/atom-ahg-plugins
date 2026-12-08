<?php

use AhgStorageManage\Services\StorageLocationService;
use AtomFramework\Http\Controllers\AhgController;
use AtomFramework\Services\CsrfService;
use Illuminate\Database\Capsule\Manager as DB;

/**
 * Scan to find, confirm or move.
 *
 * Staff type or scan a code (keyboard-wedge scanners type it and press Enter).
 * The code is looked up as a record's identifier (object number), as an item
 * barcode (information_object_physical_location.barcode, the gallery form's
 * item location) and as a container barcode or name (physical_object_extended
 * barcode, physical_object_i18n name). The page shows each record found with its
 * current container and offers:
 *  - Confirm location: a dated check in the audit trail (or, without the audit
 *    trail, a dated line in the item's location notes);
 *  - Move to: another container, picked from the list or scanned, saved in
 *    information_object_physical_location exactly as the gallery form saves it.
 */
class storageScanActions extends AhgController
{
    /** Most records a single code may list; a container holds the most. */
    public const MAX_ITEMS = 100;

    /** Containers offered in the move list; scanning covers the rest. */
    public const MAX_CONTAINERS = 1000;

    public function executeIndex($request)
    {
        $this->code = mb_substr(trim((string) $request->getParameter('code', '')), 0, 255);
        $this->items = [];
        $this->containers = [];
        $this->containerOptions = [];
        $this->csrfToken = CsrfService::generateToken();

        if ('' === $this->code) {
            return sfView::SUCCESS;
        }

        // Records by object number or item barcode.
        $ids = DB::table('information_object')->where('identifier', $this->code)
            ->limit(self::MAX_ITEMS)->pluck('id')->all();
        $ids = array_merge($ids, DB::table('information_object_physical_location')
            ->where('barcode', $this->code)->limit(self::MAX_ITEMS)->pluck('information_object_id')->all());

        // Containers by barcode or name, with what each holds.
        $containerIds = array_unique(array_merge(
            DB::table('physical_object_extended')->where('barcode', $this->code)->pluck('physical_object_id')->all(),
            DB::table('physical_object_i18n')->where('name', $this->code)->pluck('id')->all(),
            DB::table('slug')->join('physical_object', 'physical_object.id', '=', 'slug.object_id')
                ->where('slug.slug', $this->code)->pluck('slug.object_id')->all()
        ));
        foreach ($containerIds as $cid) {
            $container = $this->loadContainer((int) $cid);
            if (!$container) {
                continue;
            }
            $container->itemIds = DB::table('information_object_physical_location')
                ->where('physical_object_id', $cid)->limit(self::MAX_ITEMS)
                ->pluck('information_object_id')->all();
            $this->containers[] = $container;
            $ids = array_merge($ids, $container->itemIds);
        }

        foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MAX_ITEMS) as $id) {
            if ($item = $this->loadItem($id)) {
                $this->items[] = $item;
            }
        }

        if ($this->items) {
            $this->containerOptions = $this->containerList();
        }

        return sfView::SUCCESS;
    }

    public function executeConfirm($request)
    {
        $item = $this->postedItem($request);
        if (!$item->container_id) {
            return $this->back($request, 'error', 'This record has no container to confirm. Use Move to place it.');
        }

        $when = date('Y-m-d H:i');
        $where = $this->describe($item);
        $logged = $this->audit('location_confirm', $item, ['location' => $where], ['location' => $where, 'confirmed_at' => $when]);
        if (!$logged) {
            // No audit trail here: keep the check with the item's own location notes.
            $note = trim((string) $item->notes);
            DB::table('information_object_physical_location')->where('information_object_id', $item->id)->update([
                'notes' => ('' === $note ? '' : $note."\n").sprintf('Location confirmed %s by %s: %s', $when, $this->username(), $where),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->back($request, 'notice', sprintf('Location confirmed for %s: %s.', $item->identifier ?: $item->title, $where));
    }

    public function executeMove($request)
    {
        $item = $this->postedItem($request);

        // A scanned container code wins over the list.
        $toCode = mb_substr(trim((string) $request->getParameter('to_code', '')), 0, 255);
        $toId = '' !== $toCode ? $this->containerIdByCode($toCode) : (int) $request->getParameter('to_id');
        $to = $toId ? $this->loadContainer($toId) : null;
        if (!$to) {
            return $this->back($request, 'error', '' !== $toCode
                ? sprintf('No container has the barcode or name "%s".', $toCode)
                : 'Choose a container to move to.');
        }

        $old = ['container' => $this->describe($item), 'shelf' => $item->shelf, 'row' => $item->row, 'position' => $item->position];
        $data = ['physical_object_id' => $to->id];
        foreach (['shelf', 'row', 'position'] as $field) {
            $data[$field] = mb_substr(trim((string) $request->getParameter($field, '')), 0, 50);
        }
        if ((int) $item->container_id === (int) $to->id
            && $data['shelf'] === (string) $item->shelf && $data['row'] === (string) $item->row && $data['position'] === (string) $item->position) {
            return $this->back($request, 'error', sprintf('%s is already in %s.', $item->identifier ?: $item->title, $to->name));
        }

        require_once sfConfig::get('sf_root_dir').'/atom-framework/src/Repositories/ItemPhysicalLocationRepository.php';
        (new \AtomFramework\Repositories\ItemPhysicalLocationRepository())->saveLocationData((int) $item->id, $data);

        $moved = $this->loadItem((int) $item->id);
        $new = ['container' => $this->describe($moved), 'shelf' => $moved->shelf, 'row' => $moved->row, 'position' => $moved->position];
        $this->audit('location_move', $moved, $old, $new);

        return $this->back($request, 'notice', sprintf('Moved %s to %s.', $item->identifier ?: $item->title, $new['container']));
    }

    /** The record a confirm or move form posted, after the method and CSRF checks. */
    protected function postedItem($request)
    {
        if (!$request->isMethod('post')) {
            $this->forward404();
        }
        if (!CsrfService::validateToken((string) CsrfService::getTokenFromRequest())) {
            $this->getResponse()->setStatusCode(403);
            $this->back($request, 'error', 'The form expired. Scan the code again and retry.');
        }
        $item = $this->loadItem((int) $request->getParameter('id'));
        if (!$item) {
            $this->forward404();
        }

        return $item;
    }

    /** One record with its title, link data and current container. */
    protected function loadItem(int $id)
    {
        if ($id <= 1) {
            return null;
        }
        $culture = $this->culture();
        $item = DB::table('information_object as io')
            ->leftJoin('information_object_i18n as ioi', function ($j) use ($culture) {
                $j->on('ioi.id', '=', 'io.id')->where('ioi.culture', '=', $culture);
            })
            ->leftJoin('information_object_i18n as ios', function ($j) {
                $j->on('ios.id', '=', 'io.id')->whereColumn('ios.culture', 'io.source_culture');
            })
            ->leftJoin('slug as s', 's.object_id', '=', 'io.id')
            ->leftJoin('display_object_config as doc', 'doc.object_id', '=', 'io.id')
            ->leftJoin('information_object_physical_location as ipl', 'ipl.information_object_id', '=', 'io.id')
            ->where('io.id', $id)
            ->select('io.id', 'io.identifier', 's.slug', 'doc.object_type',
                DB::raw('COALESCE(ioi.title, ios.title) as title'),
                'ipl.id as location_id', 'ipl.physical_object_id as container_id', 'ipl.barcode',
                'ipl.shelf', 'ipl.row', 'ipl.position', 'ipl.notes')
            ->first();
        if (!$item) {
            return null;
        }
        $item->container = $item->container_id ? $this->loadContainer((int) $item->container_id) : null;
        $item->lastCheck = $this->lastCheck($id);

        return $item;
    }

    /** A container with its barcode, flat location and place in the storage tree. */
    protected function loadContainer(int $id)
    {
        $culture = $this->culture();
        $c = DB::table('physical_object as po')
            ->leftJoin('physical_object_i18n as poi', function ($j) use ($culture) {
                $j->on('poi.id', '=', 'po.id')->where('poi.culture', '=', $culture);
            })
            ->leftJoin('physical_object_i18n as pos', function ($j) {
                $j->on('pos.id', '=', 'po.id')->whereColumn('pos.culture', 'po.source_culture');
            })
            ->leftJoin('physical_object_extended as pe', 'pe.physical_object_id', '=', 'po.id')
            ->leftJoin('slug as s', 's.object_id', '=', 'po.id')
            ->where('po.id', $id)
            ->select('po.id', 's.slug', DB::raw('COALESCE(poi.name, pos.name) as name'),
                DB::raw('COALESCE(poi.location, pos.location) as location'),
                'pe.barcode', 'pe.building', 'pe.floor', 'pe.room', 'pe.aisle', 'pe.bay', 'pe.rack', 'pe.shelf')
            ->first();
        if (!$c) {
            return null;
        }
        $c->path = [];
        $placed = DB::table('ahg_physical_object_location')->where('physical_object_id', $id)->value('location_id');
        if ($placed) {
            try {
                $c->path = (new StorageLocationService($culture))->getLocationPath((int) $placed);
            } catch (\Throwable $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
            }
        }
        $flat = [];
        foreach (['building', 'floor', 'room', 'aisle', 'bay', 'rack', 'shelf'] as $f) {
            if ('' !== (string) $c->{$f}) {
                $flat[] = ucfirst($f).' '.$c->{$f};
            }
        }
        $c->flat = implode(', ', $flat) ?: (string) $c->location;

        return $c;
    }

    /** A live container by barcode, name or slug; extended rows left behind by a deleted container are skipped. */
    protected function containerIdByCode(string $code): int
    {
        return (int) (DB::table('physical_object_extended')->join('physical_object', 'physical_object.id', '=', 'physical_object_extended.physical_object_id')
            ->where('physical_object_extended.barcode', $code)->orderByDesc('physical_object.id')->value('physical_object.id')
            ?: DB::table('physical_object_i18n')->join('physical_object', 'physical_object.id', '=', 'physical_object_i18n.id')
                ->where('physical_object_i18n.name', $code)->value('physical_object.id')
            ?: DB::table('slug')->join('physical_object', 'physical_object.id', '=', 'slug.object_id')
                ->where('slug.slug', $code)->value('slug.object_id'));
    }

    /** Containers for the move list, by name. */
    protected function containerList(): array
    {
        $culture = $this->culture();

        return DB::table('physical_object as po')
            ->leftJoin('physical_object_i18n as poi', function ($j) use ($culture) {
                $j->on('poi.id', '=', 'po.id')->where('poi.culture', '=', $culture);
            })
            ->leftJoin('physical_object_i18n as pos', function ($j) {
                $j->on('pos.id', '=', 'po.id')->whereColumn('pos.culture', 'po.source_culture');
            })
            ->leftJoin('physical_object_extended as pe', 'pe.physical_object_id', '=', 'po.id')
            ->select('po.id', DB::raw('COALESCE(poi.name, pos.name) as name'), 'pe.barcode')
            ->orderBy('name')
            ->limit(self::MAX_CONTAINERS)
            ->get()->all();
    }

    /** "Recheck Rack 272 (RCK272), shelf S7" - the item's place in words. */
    protected function describe($item): string
    {
        if (!$item || !$item->container) {
            return 'no container';
        }
        $parts = [$item->container->name.($item->container->barcode ? ' ('.$item->container->barcode.')' : '')];
        foreach (['shelf', 'row', 'position'] as $f) {
            if ('' !== (string) $item->{$f}) {
                $parts[] = $f.' '.$item->{$f};
            }
        }

        return implode(', ', $parts);
    }

    /** The most recent confirmed check, from the audit trail. */
    protected function lastCheck(int $id)
    {
        try {
            return DB::table('ahg_audit_log')->where('entity_id', $id)->where('action', 'location_confirm')
                ->orderByDesc('id')->select('created_at', 'username')->first();
        } catch (\Throwable $e) {
            return null; // no audit trail on this site
        }
    }

    /** Write an audit entry; false when the audit trail is absent or switched off. */
    protected function audit(string $action, $item, array $old, array $new): bool
    {
        try {
            $path = sfConfig::get('sf_root_dir').'/plugins/ahgAuditTrailPlugin/lib/Services/AhgAuditService.php';
            if (file_exists($path)) {
                require_once $path;
            }
            if (!class_exists('AhgAuditTrail\\Services\\AhgAuditService')) {
                return false;
            }

            return null !== \AhgAuditTrail\Services\AhgAuditService::logAction($action, 'gallery' === $item->object_type ? 'GalleryWork' : 'InformationObject', (int) $item->id, [
                'title' => $item->title,
                'slug' => $item->slug,
                'module' => 'ahgStorageManagePlugin',
                'action_name' => 'storageScan',
                'old_values' => $old,
                'new_values' => $new,
                'changed_fields' => array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', $old))),
            ]);
        } catch (\Throwable $e) {
            error_log('storageScan audit: '.$e->getMessage());

            return false;
        }
    }

    protected function username(): string
    {
        $user = $this->getUser();

        return (string) ((method_exists($user, 'getUserName') ? $user->getUserName() : null) ?: 'staff');
    }

    /** Back to the scan page for the same code, with a message. */
    protected function back($request, string $type, string $message)
    {
        $this->getUser()->setFlash($type, $this->context->i18n->__($message));
        $code = mb_substr(trim((string) $request->getParameter('code', '')), 0, 255);
        $this->redirect(['module' => 'storageScan', 'action' => 'index'] + ('' !== $code ? ['code' => $code] : []));
    }
}
