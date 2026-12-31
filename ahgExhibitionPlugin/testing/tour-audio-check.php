<?php

/**
 * Offline check for the guided-tour clip rules (#283): upload type/size
 * checks and the save-time tour validation. No database needed.
 *
 *   php ahgExhibitionPlugin/testing/tour-audio-check.php [/path/to/atom-framework]
 *
 * Exit code 0 = all cases pass.
 */

$framework = $argv[1] ?? '/usr/share/nginx/archive/atom-framework';
require $framework.'/vendor/autoload.php';
require __DIR__.'/../lib/Services/ExhibitionSpaceService.php';

$fail = 0;
function check(string $label, bool $ok): void
{
    global $fail;
    echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    if (!$ok) {
        $fail++;
    }
}

$S = 'ExhibitionSpaceService';
$dir = ExhibitionSpaceService::TOUR_AUDIO_DIR;

check('mp3 accepted', null === $S::tourAudioError('intro.MP3', 1000, 'audio/mpeg'));
check('m4a as video/mp4 accepted', null === $S::tourAudioError('a.m4a', 1000, 'video/mp4'));
check('exe refused', null !== $S::tourAudioError('a.exe', 1000, 'application/x-dosexec'));
check('html renamed to mp3 refused', null !== $S::tourAudioError('a.mp3', 1000, 'text/html'));
check('empty refused', null !== $S::tourAudioError('a.mp3', 0, 'audio/mpeg'));
check('over 25 MB refused', null !== $S::tourAudioError('a.wav', 25 * 1024 * 1024 + 1, 'audio/wav'));
check('25 MB exactly accepted', null === $S::tourAudioError('a.wav', 25 * 1024 * 1024, 'audio/x-wav'));

$good = [['name' => 'Highlights', 'stops' => [
    ['io_id' => 5, 'narration' => 'Transcript text', 'audio' => $dir.'/main-abc123.mp3'],
    ['io_id' => 6, 'narration' => '', 'audio' => ''],
]]];
check('valid tour has no errors', [] === $S::tourErrors($good, [5, 6]));
check('placement check skipped when null', [] === $S::tourErrors($good, null));

$noTranscript = [['name' => 'T', 'stops' => [['io_id' => 5, 'narration' => '  ', 'audio' => $dir.'/x-1.mp3']]]];
check('clip without transcript refused', 1 === count($S::tourErrors($noTranscript, [5])));

foreach (['https://evil.example/a.mp3', 'javascript:alert(1)', $dir.'/../../../secret.mp3', $dir.'/a.php'] as $bad) {
    $t = [['name' => 'T', 'stops' => [['io_id' => 5, 'narration' => 'x', 'audio' => $bad]]]];
    check('foreign clip refused: '.$bad, 1 === count($S::tourErrors($t, [5])));
}

$notPlaced = [['name' => 'T', 'stops' => [['io_id' => 99, 'narration' => 'x', 'audio' => '']]]];
check('object not in building refused', 1 === count($S::tourErrors($notPlaced, [5])));
check('non-array tour refused', 1 === count($S::tourErrors(['junk'], [5])));

echo $fail ? "{$fail} FAILED".PHP_EOL : 'ALL PASS'.PHP_EOL;
exit($fail ? 1 : 0);
