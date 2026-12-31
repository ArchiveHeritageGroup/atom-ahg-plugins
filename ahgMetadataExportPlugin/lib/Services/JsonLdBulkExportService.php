<?php

/**
 * JsonLdBulkExportService - descriptions, authority records or repositories as
 * one JSON-LD document (an @graph of nodes), in schema.org or RiC-O (#297).
 *
 * Descriptions pass the same access filter as the single-record export
 * (metadataExportActions::mayExport): editors and administrators may export any
 * record; everyone else, and every public dump, gets only published records
 * that no classification, donor restriction, embargo, ICIP or ODRL rule hides.
 * Authority records and repositories carry no publication status in AtoM and are
 * public pages, so they are not filtered; donors, rights holders and users are
 * actors too and are never exported.
 *
 * @package    ahgMetadataExportPlugin
 * @author     The Archive and Heritage Group (Pty) Ltd
 */

namespace AhgMetadataExport\Services;

use AhgMetadataExport\Exporters\RicoExporter;
use AhgMetadataExport\Exporters\SchemaOrgExporter;
use Illuminate\Database\Capsule\Manager as DB;

class JsonLdBulkExportService
{
    public const TYPES = ['descriptions', 'authorities', 'repositories'];
    public const VOCABULARIES = ['schema-org', 'rico'];

    protected const PUBLISHED = 160;
    protected const PUBLICATION_STATUS_TYPE = 158;

    /** @var bool editor or administrator: the mayExport bypass */
    protected $staff;

    /** @var int|null user the access filter answers for; null = signed-out visitor */
    protected $userId;

    /** @var array<int, true>|null */
    protected $restricted;

    /** @var array<int, bool> */
    protected $parentCache = [];

    /** @var bool */
    protected $includeDrafts = false;

    public function __construct(?int $userId, bool $staff)
    {
        $this->userId = $userId;
        $this->staff = $staff;
    }

    /**
     * The access rule for one description, kept free of the database so
     * tests/jsonld-bulk-check.php can prove it.
     */
    public static function mayInclude(bool $staff, bool $includeDrafts, ?int $statusId, bool $restricted): bool
    {
        if ($staff) {
            return $includeDrafts || self::PUBLISHED === $statusId;
        }

        return self::PUBLISHED === $statusId && !$restricted;
    }

    /**
     * Open the document. Nodes follow through writeNode(), then close().
     *
     * @param resource     $handle
     * @param array|string $context
     */
    public static function open($handle, $context): void
    {
        fwrite($handle, '{"@context":'.json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).',"@graph":[');
    }

    /**
     * @param resource $handle
     */
    public static function writeNode($handle, array $node, bool $first): void
    {
        unset($node['@context']);
        fwrite($handle, ($first ? "\n" : ",\n").json_encode($node, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param resource $handle
     */
    public static function close($handle): void
    {
        fwrite($handle, "\n]}\n");
    }

    /**
     * Ids to export, in id order. $limit 0 = no limit; $afterId pages through.
     *
     * @return int[]
     */
    public function candidateIds(string $type, ?int $repositoryId, bool $includeDrafts, int $limit = 0, int $afterId = 0): array
    {
        $this->includeDrafts = $this->staff && $includeDrafts;

        if ('descriptions' === $type) {
            $query = DB::table('information_object as io')
                ->leftJoin('status as s', function ($j) {
                    $j->on('s.object_id', '=', 'io.id')->where('s.type_id', '=', self::PUBLICATION_STATUS_TYPE);
                })
                ->where('io.id', '>', 1)
                ->where('io.id', '>', $afterId);
            if ($repositoryId) {
                $query->where('io.repository_id', $repositoryId);
            }
            if (!$this->includeDrafts) {
                $query->where('s.status_id', self::PUBLISHED);
            }
            $ids = [];
            // Filtered in PHP: the restricted list can be long, and a NOT IN on
            // it would also have to be repeated for every page.
            foreach ($query->orderBy('io.id')->select('io.id', 's.status_id')->cursor() as $row) {
                if (self::mayInclude($this->staff, $this->includeDrafts, null === $row->status_id ? null : (int) $row->status_id, $this->isRestricted((int) $row->id))) {
                    $ids[] = (int) $row->id;
                    if ($limit && count($ids) >= $limit) {
                        break;
                    }
                }
            }

            return $ids;
        }

        // Authority records are rows whose object class is exactly QubitActor:
        // that leaves out repositories, donors, rights holders and users.
        $class = 'repositories' === $type ? 'QubitRepository' : 'QubitActor';
        $query = DB::table('object as o')
            ->where('o.class_name', $class)
            ->whereNotIn('o.id', [3, 6]) // actor and repository roots
            ->where('o.id', '>', $afterId)
            ->orderBy('o.id');
        if ($limit) {
            $query->limit($limit);
        }

        return array_map('intval', $query->pluck('o.id')->all());
    }

    /**
     * Write the whole document for these ids. Returns the number of nodes.
     *
     * @param resource $handle
     * @param iterable<int> $ids
     */
    public function write($handle, string $type, string $vocabulary, iterable $ids): int
    {
        $exporter = 'rico' === $vocabulary ? new RicoExporter() : new SchemaOrgExporter();
        $options = [
            'includeChildren' => false, // flat: the parent link carries the hierarchy
            'includeDigitalObjects' => true,
            'includeDrafts' => $this->includeDrafts,
            'includeAccessions' => $this->staff, // accessions name donors
            'includeContext' => false,
            'prettyPrint' => false,
            'allowedParent' => function (int $parentId): bool {
                return $this->parentAllowed($parentId);
            },
        ];

        self::open($handle, $exporter->getContext());
        $count = 0;
        foreach ($ids as $id) {
            $resource = $this->load($type, $id);
            if (!$resource) {
                continue;
            }
            try {
                $node = $exporter->buildNode($resource, $options);
            } catch (\Exception $e) {
                \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__).':'.__LINE__);
                continue;
            }
            if ($node) {
                self::writeNode($handle, $node, 0 === $count);
                ++$count;
            }
        }
        self::close($handle);

        return $count;
    }

    protected function load(string $type, int $id)
    {
        switch ($type) {
            case 'repositories':
                return \QubitRepository::getById($id);
            case 'authorities':
                return \QubitActor::getById($id);
            default:
                return \QubitInformationObject::getById($id);
        }
    }

    /**
     * A parent is named only when the reader could export it too.
     */
    protected function parentAllowed(int $parentId): bool
    {
        if (!isset($this->parentCache[$parentId])) {
            $status = DB::table('status')->where('object_id', $parentId)->where('type_id', self::PUBLICATION_STATUS_TYPE)->value('status_id');
            $this->parentCache[$parentId] = self::mayInclude($this->staff, $this->includeDrafts, null === $status ? null : (int) $status, $this->isRestricted($parentId));
        }

        return $this->parentCache[$parentId];
    }

    protected function isRestricted(int $objectId): bool
    {
        if ($this->staff) {
            return false;
        }
        if (null === $this->restricted) {
            $this->restricted = array_fill_keys(array_map('intval', \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->getRestrictedObjectIds($this->userId)), true);
        }

        return isset($this->restricted[$objectId]);
    }
}
