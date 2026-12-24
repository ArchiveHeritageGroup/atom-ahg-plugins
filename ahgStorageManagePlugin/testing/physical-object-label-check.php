<?php

/**
 * Physical object label check (#317, upstream #2279): the autocomplete label.
 *
 *   php ahgStorageManagePlugin/testing/physical-object-label-check.php
 *
 * Offline: no database, no Symfony. Exit code 0 = every check passes.
 */
// Stand-in for Symfony's escaping decorator, so the unwrap path is covered.
abstract class sfOutputEscaper
{
    protected $value;

    public function __construct($value)
    {
        $this->value = $value;
    }

    public function getRawValue()
    {
        return $this->value;
    }
}
class FakeDecorator extends sfOutputEscaper
{
}

require dirname(__DIR__).'/lib/PhysicalObjectLabel.php';

use AhgStorageManage\PhysicalObjectLabel;

$failed = 0;
$check = function (string $name, string $got, string $want) use (&$failed) {
    $ok = $got === $want;
    echo $ok ? 'PASS ' : 'FAIL ', $name, $ok ? '' : " (got '{$got}', want '{$want}')", "\n";
    $failed += $ok ? 0 : 1;
};

$row = (object) ['id' => 1, 'slug' => 'b1', 'name' => 'Box 1', 'location' => 'Shelf A', 'type_name' => 'Box'];
$check('row with type and location', PhysicalObjectLabel::label($row), 'Box: Box 1 - Shelf A');
$check('row without type', PhysicalObjectLabel::label((object) ['name' => 'Box 1', 'location' => 'Shelf A', 'type_name' => null]), 'Box 1 - Shelf A');
$check('row without location', PhysicalObjectLabel::label((object) ['name' => 'Box 1', 'location' => '', 'type_name' => 'Box']), 'Box: Box 1');
$check('row name only', PhysicalObjectLabel::label((object) ['name' => 'Box 1']), 'Box 1');
$check('array row', PhysicalObjectLabel::label(['name' => 'Folder 2', 'location' => 'Bay 3', 'type_name' => 'Folder']), 'Folder: Folder 2 - Bay 3');

$propel = new class {
    public function getLabel()
    {
        return 'Hollinger box: HB-7 - Strongroom 2';
    }
};
$check('object with getLabel', PhysicalObjectLabel::label($propel), 'Hollinger box: HB-7 - Strongroom 2');
$check('escaping decorator unwrapped', PhysicalObjectLabel::label(new FakeDecorator($row)), 'Box: Box 1 - Shelf A');
$check('decorated object with getLabel', PhysicalObjectLabel::label(new FakeDecorator($propel)), 'Hollinger box: HB-7 - Strongroom 2');

exit($failed ? 1 : 0);
