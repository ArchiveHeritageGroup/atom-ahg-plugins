<?php

namespace AhgStorageManage;

/**
 * Full label for a physical object: "Type: Name - Location".
 *
 * Matches QubitPhysicalObject::getLabel(), which upstream AtoM 2.11 uses in
 * the physical object autocomplete (artefactual/atom#2279). Works for a Propel
 * object and for the plain row PaginationService returns in standalone mode
 * (columns name, location, type_name). The result is NOT escaped.
 */
class PhysicalObjectLabel
{
    public static function label($item): string
    {
        // Templates receive Symfony's escaping decorator; read the raw object.
        // The caller escapes the returned label, as base escapes getLabel().
        if ($item instanceof \sfOutputEscaper) {
            $item = $item->getRawValue();
        }

        if (is_object($item) && method_exists($item, 'getLabel')) {
            return (string) $item->getLabel();
        }

        $row = (array) $item;
        $label = '';

        if (0 < strlen((string) ($row['type_name'] ?? ''))) {
            $label .= $row['type_name'].': ';
        }

        $label .= (string) ($row['name'] ?? '');

        if (0 < strlen((string) ($row['location'] ?? ''))) {
            $label .= ' - '.$row['location'];
        }

        return $label;
    }
}
