<?php

/*
 * This file is part of the Access to Memory (AtoM) software.
 *
 * Access to Memory (AtoM) is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Affero General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Access to Memory (AtoM) is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Access to Memory (AtoM).  If not, see <http://www.gnu.org/licenses/>.
 */

class InformationObjectTreeViewAction extends sfAction
{
    public function execute($request)
    {
        $this->resource = $this->getRoute()->resource;

        // Guard the class before touching the resource: the catch-all route
        // /:slug/:module/:action resolves any object's slug with no class check, so a
        // repository or actor slug reaches this information-object action. See
        // CH-000066 and docs/sessions/2026-09-18-informationobject-reports-slug-class-guard.md
        if (!$this->resource instanceof QubitInformationObject) {
            $this->forward404();
        }

        // Number of siblings that we are showing above and below the current node
        // It's good to keep this number small since getTreeViewSiblings can be very
        // slow (when sorting by title or identifierTitle)
        $numberOfPreviousOrNextSiblings = 4;
        $this->siblingCountNext = 0;
        $this->siblingCountPrev = 0;

        switch ($request->show) {
            case 'prevSiblings':
                $this->items = $this->resource->getTreeViewSiblings(['limit' => $numberOfPreviousOrNextSiblings + 1, 'position' => 'previous'], $this->siblingCountPrev);
                $this->hasPrevSiblings = count($this->items) > $numberOfPreviousOrNextSiblings;

                if ($this->hasPrevSiblings) {
                    array_pop($this->items);
                }

                // Reverse array
                $this->items = array_reverse($this->items);

                break;

            case 'nextSiblings':
                $this->items = $this->resource->getTreeViewSiblings(['limit' => $numberOfPreviousOrNextSiblings + 1, 'position' => 'next'], $this->siblingCountNext);
                $this->hasNextSiblings = count($this->items) > $numberOfPreviousOrNextSiblings;

                if ($this->hasNextSiblings) {
                    array_pop($this->items);
                }

                break;

            case 'item':
            default:
                list($this->items, $this->hasNextSiblings) = $this->resource->getTreeViewChildren(['numberOfPreviousOrNextSiblings' => $numberOfPreviousOrNextSiblings], $this->siblingCountNext);
        }

        // #252: base drops only drafts; embargoed, classified, donor-restricted, ICIP and ODRL records go too.
        // ponytail: filtered after paging, so a page of hidden records ends the "more" link; page in SQL if that bites.
        $this->items = \AtomExtensions\Services\Search\SearchAccessFilterService::getInstance()->filterVisible($this->items);
        if (!$this->items) {
            $this->hasPrevSiblings = $this->hasNextSiblings = false;
        }
    }
}
