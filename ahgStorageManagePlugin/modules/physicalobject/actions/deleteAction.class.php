<?php

use AtomFramework\Http\Controllers\AhgController;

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

/**
 * Physical Object deletion.
 *
 * @author     David Juhasz <david@artefactual.com>
 */
class PhysicalObjectDeleteAction extends AhgController
{
    public function execute($request)
    {
        $this->form = new sfForm();

        $this->resource = $this->getRoute()->resource;

        if (class_exists('Criteria')) {
            $criteria = new Criteria();
            $criteria->add(QubitRelation::SUBJECT_ID, $this->resource->id);
            $criteria->addJoin(QubitRelation::OBJECT_ID, QubitInformationObject::ID);
            $this->informationObjects = QubitInformationObject::get($criteria);
        } else {
            $this->informationObjects = \Illuminate\Database\Capsule\Manager::table('relation')
                ->join('information_object', 'relation.object_id', '=', 'information_object.id')
                ->where('relation.subject_id', $this->resource->id)
                ->select('information_object.*')
                ->get();
        }

        $this->form->setValidator('next', new sfValidatorString());
        $this->form->setWidget('next', new sfWidgetFormInputHidden());

        if ($request->isMethod('delete')) {
            $this->form->bind($request->getPostParameters());

            if ($this->form->isValid()) {
                // Dual-mode delete (WP18)
                if (class_exists('\\AtomFramework\\Services\\Delete\\EntityDeleteService')) {
                    \AtomFramework\Services\Delete\EntityDeleteService::delete($this->resource->id);
                } else {
                    $this->resource->delete();
                }

                // Only a path on this site: never a full or protocol-relative address.
                $next = (string) $this->form->getValue('next');
                if ('' !== $next && '/' === $next[0] && !str_starts_with($next, '//') && !str_contains($next, '\\')) {
                    $this->redirect($next);
                }

                $this->redirect('@homepage');
            }
        }
    }
}
