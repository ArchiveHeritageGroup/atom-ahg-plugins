<?php
/**
 * The derivative gate's decision, kept apart from the database so it can be
 * tested offline (testing/derivative-gate-check.php).
 *
 * The same file can be attached to more than one description: identical
 * uploads share one folder and file name. So the gate is given every
 * description that holds the requested path and name, and grants the file
 * when any one of them is open to an anonymous visitor under the usual
 * rules (published, not on the restriction list, file not embargoed). It
 * refuses when none is, and when there is no description at all.
 */

declare(strict_types=1);

/**
 * @param array<int, array{object_id:int, usage_id:int}> $holders every description holding the file, with the file's usage
 * @param callable(int): bool                             $isPublished
 * @param array<int, mixed>                               $restricted  object id => anything, for descriptions closed to anonymous visitors
 * @param callable(int, int): bool                        $isEmbargoed object id, usage id
 *
 * @return int 200 to serve the file, 403 for the full AtoM check
 */
function derivative_gate_decide(array $holders, callable $isPublished, array $restricted, callable $isEmbargoed): int
{
    foreach ($holders as $holder) {
        $objectId = (int) $holder['object_id'];
        if ($objectId <= 1) {
            continue; // not a description's file
        }
        if (!$isPublished($objectId) || isset($restricted[$objectId])) {
            continue;
        }
        if ($isEmbargoed($objectId, (int) $holder['usage_id'])) {
            continue;
        }

        return 200;
    }

    return 403; // unknown file, or no holder open to this visitor
}
