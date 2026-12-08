<?php

use AtomFramework\Http\Controllers\AhgController;
use Illuminate\Database\Capsule\Manager as DB;

class galleryBrowseAction extends AhgController
{
    public function execute($request)
    {
        if (\AtomExtensions\Database\DatabaseBootstrap::getCapsule() === null) {
            \AtomExtensions\Database\DatabaseBootstrap::initializeFromAtom();
        }

        $page = max(1, (int) $request->getParameter('page', 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        // Get thumbnail usage ID
        $thumbnailUsageId = DB::table('term_i18n')
            ->where('name', 'Thumbnail')
            ->value('id') ?? 142;

        $query = DB::table('information_object as io')
            ->join('information_object_i18n as ioi', function ($j) {
                $j->on('io.id', '=', 'ioi.id')->where('ioi.culture', '=', \AtomExtensions\Helpers\CultureHelper::getCulture());
            })
            ->join('slug as s', 'io.id', '=', 's.object_id')
            ->leftJoin('digital_object as do_master', function ($j) {
                $j->on('io.id', '=', 'do_master.object_id')
                  ->whereNull('do_master.parent_id');
            })
            ->leftJoin('digital_object as do_thumb', function ($j) use ($thumbnailUsageId) {
                $j->on('do_thumb.parent_id', '=', 'do_master.id')
                  ->where('do_thumb.usage_id', '=', $thumbnailUsageId);
            })
            ->where('io.display_standard_id', \AtomFramework\Helpers\DisplayStandardHelper::getTermIdByCode('gallery'));

        // #184: unauthenticated visitors see PUBLISHED records only (status
        // type 158 / status_id 160). Staff (any authed user) see drafts too.
        if (!$this->getUser()->isAuthenticated()) {
            $query->whereExists(function ($sub) {
                $sub->selectRaw('1')->from('status')
                    ->whereColumn('status.object_id', 'io.id')
                    ->where('status.type_id', 158)
                    ->where('status.status_id', 160);
            });
        }

        // Free-text search: title, object number, artist (linked creator or the
        // artist display text) and the rest of the gallery fields such as medium.
        $this->query = trim((string) $request->getParameter('query', ''));
        if ('' !== $this->query) {
            $like = '%'.addcslashes($this->query, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('ioi.title', 'like', $like)
                    ->orWhere('io.identifier', 'like', $like)
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->selectRaw('1')->from('event as e')
                            ->join('actor_i18n as ai', 'ai.id', '=', 'e.actor_id')
                            ->whereColumn('e.object_id', 'io.id')
                            ->where('ai.authorized_form_of_name', 'like', $like);
                    })
                    ->orWhereExists(function ($sub) use ($like) {
                        $sub->selectRaw('1')->from('property as p')
                            ->join('property_i18n as pi', 'pi.id', '=', 'p.id')
                            ->whereColumn('p.object_id', 'io.id')
                            ->where('p.name', 'galleryData')
                            ->where('pi.value', 'like', $like);
                    });
            });
        }

        $this->total = $query->count();
        $this->totalPages = ceil($this->total / $limit);
        $this->currentPage = $page;

        $this->items = $query->orderBy('ioi.title')
            ->offset($offset)
            ->limit($limit)
            ->select(
                'io.id',
                'io.identifier',
                'ioi.title',
                's.slug',
                'do_master.id as digital_object_id',
                'do_master.path as master_path',
                'do_master.name as master_name',
                'do_master.mime_type',
                'do_thumb.path as thumb_path',
                'do_thumb.name as thumb_name'
            )
            ->get()
            ->all();
    }
}
