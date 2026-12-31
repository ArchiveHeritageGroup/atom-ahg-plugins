<?php

/**
 * Archival tree drag and drop to a new parent (#290): when a move is refused.
 * Pure rules, no database, so tests/treeview-move-check.php can run them.
 */
class TreeviewMoveRules
{
    public const ROOT_ID = 1;

    /**
     * @param array $node   id, lft, rgt, parentId of the unit being moved
     * @param array $target id, lft, rgt of the proposed new parent
     *
     * @return string|null a refusal key (see message()), or null when the move may go ahead
     */
    public static function refusal(array $node, array $target, bool $canEditNode, bool $canEditOldParent, bool $canEditNewParent): ?string
    {
        if (self::ROOT_ID === (int) $node['id']) {
            return 'root';
        }
        if (self::ROOT_ID === (int) $target['id']) {
            return 'top_level';
        }
        // Its own descendant, or itself: the nested set would fold into itself.
        if ((int) $target['lft'] >= (int) $node['lft'] && (int) $target['rgt'] <= (int) $node['rgt']) {
            return 'descendant';
        }
        if ((int) $target['id'] === (int) $node['parentId']) {
            return 'same_parent';
        }
        if (!$canEditNode) {
            return 'rights_node';
        }
        if (!$canEditOldParent) {
            return 'rights_old_parent';
        }
        if (!$canEditNewParent) {
            return 'rights_new_parent';
        }

        return null;
    }

    public static function message(string $key): string
    {
        return [
            'root' => 'The top of the tree cannot be moved.',
            'top_level' => 'To make a unit top-level, use the Move form.',
            'descendant' => 'A unit cannot be moved into itself or into one of its own lower levels.',
            'same_parent' => 'The unit is already under that parent.',
            'rights_node' => 'You may not edit this unit.',
            'rights_old_parent' => 'You may not edit the unit it is under now.',
            'rights_new_parent' => 'You may not edit the unit you dropped it on.',
        ][$key] ?? 'The move was refused.';
    }
}
