<?php

/**
 * Which files of a description an API caller may be given: thumbnail, reference
 * copy, master, file text and the IIIF manifest. One decision, used by every
 * read that could hand out a file or a link to one, so a record whose files are
 * withheld gives no link to them anywhere in the API.
 *
 * Files are withheld when any of these holds:
 *   - the rights in force (ApiRights) carry a Local Contexts label that asks for
 *     no reuse (TK Secret/Sacred, Community Use Only, Women Restricted, Men
 *     Restricted), or disallow render, disseminate or use. Rules are combined
 *     strictest first: one disallow anywhere wins, whatever the order;
 *   - the rights could not be read (fails closed);
 *   - an embargo on the record or above it withholds that kind of file
 *     (SearchAccessFilterService::isFileEmbargoed, the rule the web view uses),
 *     unless the caller may edit the record;
 *   - AtoM's own readThumbnail / readReference / readMaster check refuses it.
 *
 * Rights-based withholding applies to every key, staff included: the API cannot
 * tell an assistant from any other key holder, and the labels concerned ask that
 * the material not be passed on at all.
 */
class ApiDisclosure
{
    /** Local Contexts codes whose material is not to be reused or passed on. */
    public const NO_REUSE_LABELS = ['tk_s', 'tk_co', 'tk_wr', 'tk_mr'];

    /** PREMIS acts that, when disallowed, mean a file may not be shown or passed on. */
    public const NO_SHOW_ACTS = ['render', 'disseminate', 'use'];

    private const STRICTNESS = ['allow' => 0, 'conditional' => 1, 'disallow' => 2];

    /**
     * The combined rights decision for a rights block from ApiRights::forObject().
     *
     * @return array{use: string, acts: array<string,string>, why: ?string}
     *                                                                       use is withheld, conditions or not_stated
     */
    public static function rightsDecision(array $rights): array
    {
        $why = [];
        if (!empty($rights['unavailable'])) {
            $why[] = 'the rights for this record could not be read';
        }
        foreach ((array) ($rights['labels'] ?? []) as $label) {
            if (in_array($label['code'] ?? '', self::NO_REUSE_LABELS, true)) {
                $why[] = (string) ($label['label'] ?? $label['code']);
            }
        }
        $acts = [];
        foreach ((array) ($rights['rules'] ?? []) as $rule) {
            foreach ((array) ($rule['grants'] ?? []) as $act => $grant) {
                // An unknown restriction counts as conditional, never as allow.
                $restriction = (string) (((array) $grant)['restriction'] ?? 'conditional');
                $rank = self::STRICTNESS[$restriction] ?? 1;
                if (!isset($acts[$act]) || $rank > (self::STRICTNESS[$acts[$act]] ?? 1)) {
                    $acts[$act] = $restriction;
                }
            }
        }
        foreach (self::NO_SHOW_ACTS as $act) {
            if ('disallow' === ($acts[$act] ?? null)) {
                $why[] = $act.' disallowed';
            }
        }
        $stated = !empty($rights['rules']) || !empty($rights['labels']);

        return [
            'use' => $why ? 'withheld' : ($stated ? 'conditions' : 'not_stated'),
            'acts' => $acts,
            'why' => $why ? implode('; ', array_values(array_unique($why))) : null,
        ];
    }

    /**
     * What this caller may have of a description's files.
     *
     * @return array{thumbnail: bool, reference: bool, master: bool, withheld: ?string}
     */
    public static function forDescription(int $objectId, array $rights, \sfUser $user): array
    {
        $none = ['thumbnail' => false, 'reference' => false, 'master' => false];
        $decision = self::rightsDecision($rights);
        if ('withheld' === $decision['use']) {
            return $none + ['withheld' => $decision['why']];
        }

        $resource = \QubitInformationObject::getById($objectId);
        if (!$resource) {
            return $none + ['withheld' => 'the record could not be read'];
        }

        try {
            $bypass = \QubitAcl::check($resource, 'update');
            $userId = $user->isAuthenticated() ? (int) $user->getAttribute('user_id') : null;
            $filter = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance();
            $embargoed = fn (int $usage) => !$bypass && $filter->isFileEmbargoed($objectId, $usage, $userId ?: null);

            $out = [
                'thumbnail' => !$embargoed(\QubitTerm::THUMBNAIL_ID) && \QubitAcl::check($resource, 'readThumbnail'),
                'reference' => !$embargoed(\QubitTerm::REFERENCE_ID) && \QubitAcl::check($resource, 'readReference'),
                'master' => !$embargoed(\QubitTerm::MASTER_ID) && \QubitAcl::check($resource, 'readMaster'),
            ];
        } catch (\Throwable $e) {
            error_log('api.disclosure_failed: '.$e->getMessage());

            return $none + ['withheld' => 'access to the files could not be checked'];
        }

        $withheld = null;
        if (!$out['thumbnail'] && !$out['reference'] && !$out['master']) {
            $withheld = 'you may not view this record\'s files';
        }

        return $out + ['withheld' => $withheld];
    }
}
