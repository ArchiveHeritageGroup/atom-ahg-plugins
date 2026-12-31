<?php

/**
 * Runnable check for the discussion rules (#296). No database needed:
 *   php ahgDiscussionPlugin/tests/discussion-check.php
 */

require __DIR__.'/../lib/Services/DiscussionService.php';

use AhgDiscussion\Services\DiscussionService as D;

$fail = 0;
$check = function (string $what, $got, $expected) use (&$fail) {
    $ok = $got === $expected;
    echo ($ok ? 'PASS ' : 'FAIL ').$what.($ok ? '' : ' - got '.var_export($got, true))."\n";
    $ok || ++$fail;
};

// Roles from acl groups (99 authenticated, 100 admin, 101 editor, 102 contributor, 103 translator)
$check('admin', D::roleFromGroups([99, 100]), 'admin');
$check('editor is staff', D::roleFromGroups([99, 101]), 'staff');
$check('translator is staff', D::roleFromGroups(['103']), 'staff');
$check('authenticated only is researcher', D::roleFromGroups([99]), 'researcher');

// Who may use threads
$check('guest never', D::roleMayUse(null, true), false);
$check('researcher off by default setting', D::roleMayUse('researcher', false), false);
$check('researcher when switched on', D::roleMayUse('researcher', true), true);
$check('staff always', D::roleMayUse('staff', false), true);

// Moderators
$check('editor moderates', D::groupsMayModerate([99, 101]), true);
$check('contributor does not', D::groupsMayModerate([99, 102]), false);
$check('admin moderates', D::groupsMayModerate([100]), true);

// Record visibility: [role, status, restricted]
$check('researcher, published', D::roleMaySeeRecord('researcher', 160, false), true);
$check('researcher, draft', D::roleMaySeeRecord('researcher', 159, false), false);
$check('researcher, classified', D::roleMaySeeRecord('researcher', 160, true), false);
$check('staff, draft', D::roleMaySeeRecord('staff', 159, false), true);
$check('staff, classified', D::roleMaySeeRecord('staff', 160, true), false);
$check('admin, classified draft', D::roleMaySeeRecord('admin', 159, true), true);

// Mentions
$check('two mentions', D::parseMentions('Hi @anna and @ben.smith, see this.'), ['anna', 'ben.smith']);
$check('email address is not a mention', D::parseMentions('mail me at piet@example.org'), []);
$check('duplicates once, case-insensitive', D::parseMentions('@Anna @anna @ANNA'), ['Anna']);
$check('start of text and line', D::parseMentions("@a1\n@b-2"), ['a1', 'b-2']);

// Rendering escapes and marks only resolved names
$html = D::renderBody("<script>x</script> @anna @ghost\nline", ['anna']);
$check('escaped', false === strpos($html, '<script>'), true);
$check('resolved marked', false !== strpos($html, '<strong class="discussion-mention">@anna</strong>'), true);
$check('unresolved plain', false === strpos($html, '>@ghost<'), true);
$check('line break kept', false !== strpos($html, '<br />'), true);

echo $fail ? "\n{$fail} check(s) failed\n" : "\nAll checks passed\n";
exit($fail ? 1 : 0);
