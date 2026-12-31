<?php

/**
 * Offline check that a redacted copy really drops the covered content.
 *
 * No database and no Symfony: it drives VisualRedactionService's own PDF and
 * image paths directly, on files it makes itself, and then inspects the output
 * with the tools a reviewer would use.
 *
 *   php ahgRedactionPlugin/tests/redaction-check.php [path/to/atom-framework/vendor/autoload.php]
 *
 * Needs python3 with PyMuPDF, poppler-utils (pdftotext, pdftoppm), qpdf and GD.
 * Exit code 0 = every check passed.
 */
$autoload = $argv[1] ?? dirname(__DIR__, 3).'/atom-framework/vendor/autoload.php';
foreach ([$autoload, '/usr/share/nginx/archive/atom-framework/vendor/autoload.php'] as $candidate) {
    if (is_file($candidate)) {
        require $candidate;

        break;
    }
}
if (!class_exists('Illuminate\Support\Collection')) {
    fwrite(STDERR, "Illuminate collections not found; pass the framework's vendor/autoload.php\n");
    exit(2);
}
require dirname(__DIR__).'/lib/Service/VisualRedactionService.php';

use AhgRedactionPlugin\Service\VisualRedactionService;
use Illuminate\Support\Collection;

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    if (!$ok) {
        ++$failures;
    }
}

function region(int $id, int $page, float $x, float $y, float $w, float $h): object
{
    return (object) [
        'id' => $id,
        'page_number' => $page,
        'coordinates' => json_encode(['x' => $x, 'y' => $y, 'width' => $w, 'height' => $h]),
        'normalized' => 1,
        'color' => '#000000',
    ];
}

$dir = sys_get_temp_dir().'/redaction-check-'.getmypid();
mkdir($dir, 0700, true);
register_shutdown_function(static function () use ($dir) {
    array_map('unlink', glob($dir.'/*') ?: []);
    @rmdir($dir);
});

$ref = new ReflectionClass(VisualRedactionService::class);
$service = $ref->newInstanceWithoutConstructor();
$pdfMethod = $ref->getMethod('applyPdfRedactions');
$pdfMethod->setAccessible(true);
$imgMethod = $ref->getMethod('applyImageRedactions');
$imgMethod->setAccessible(true);

// ---- 1. PDF: text layer, embedded image, metadata, a rotated page -------
// Page 1 (A4, 595 x 842): SECRET-NAME at (72,100), PUBLIC-LINE at (72,700),
// a red image block at 300-400 x 300-400, and the secret in the title.
// Page 2 is rotated 90 degrees with ROTATED-SECRET near the top of the
// unrotated page, which shows at the right of the displayed page.
$make = <<<'PY'
import fitz, sys
doc = fitz.open()
p = doc.new_page(width=595, height=842)
p.insert_text((72, 100), "SECRET-NAME", fontsize=20)
p.insert_text((72, 700), "PUBLIC-LINE", fontsize=20)
pix = fitz.Pixmap(fitz.csRGB, fitz.IRect(0, 0, 50, 50), False)
pix.set_rect(pix.irect, (255, 0, 0))
p.insert_image(fitz.Rect(300, 300, 400, 400), pixmap=pix)
p2 = doc.new_page(width=595, height=842)
p2.insert_text((72, 100), "ROTATED-SECRET", fontsize=20)
p2.insert_text((72, 700), "ROTATED-PUBLIC", fontsize=20)
p2.set_rotation(90)
doc.set_metadata({"title": "SECRET-NAME file", "subject": "SECRET-NAME"})
doc.save(sys.argv[1])
PY;
$in = $dir.'/in.pdf';
$out = $dir.'/out.pdf';
file_put_contents($dir.'/make.py', $make);
exec('python3 '.escapeshellarg($dir.'/make.py').' '.escapeshellarg($in).' 2>&1', $o, $rc);
check('test PDF built', 0 === $rc && is_file($in));
$inHash = hash_file('sha256', $in);

// Displayed page 2 is 842 wide x 595 high; ROTATED-SECRET sits about x 737-757,
// y 72-245 there (pdftotext -bbox reports displayed coordinates).
$regions = new Collection([
    region(1, 1, 60 / 595, 75 / 842, 220 / 595, 35 / 842),       // SECRET-NAME
    region(2, 1, 290 / 595, 290 / 842, 120 / 595, 120 / 842),    // red image
    region(3, 2, 725 / 842, 60 / 595, 45 / 842, 200 / 595),      // ROTATED-SECRET
]);
$result = $pdfMethod->invoke($service, $in, $out, $regions);
check('PDF apply reports success with all 3 regions applied', !empty($result['success']) && 3 === (int) ($result['regions_applied'] ?? 0));
check('original PDF unchanged', $inHash === hash_file('sha256', $in));
check('result does not echo server paths', !isset($result['input']) && !isset($result['output']));

$text = (string) shell_exec('pdftotext '.escapeshellarg($out).' - 2>/dev/null');
check('covered text gone from text layer (SECRET-NAME)', false === strpos($text, 'SECRET-NAME'));
check('covered text gone on rotated page (ROTATED-SECRET)', false === strpos($text, 'ROTATED-SECRET'));
check('uncovered text kept (PUBLIC-LINE, ROTATED-PUBLIC)', false !== strpos($text, 'PUBLIC-LINE') && false !== strpos($text, 'ROTATED-PUBLIC'));

// Raw bytes, decompressed: the string must not survive anywhere in the file
// (content streams, metadata, XMP, leftover objects).
exec('qpdf --qdf --object-streams=disable '.escapeshellarg($out).' '.escapeshellarg($dir.'/qdf.pdf').' 2>&1', $o, $rc);
$raw = (string) @file_get_contents($dir.'/qdf.pdf');
check('decompressed file has no SECRET-NAME anywhere (incl. metadata)', '' !== $raw && false === strpos($raw, 'SECRET-NAME'));
check('decompressed file has no ROTATED-SECRET anywhere', '' !== $raw && false === stripos($raw, 'ROTATED-SECRET'));

// Pixels: render page 1 and sample the centre of the image block.
exec('pdftoppm -f 1 -l 1 -r 72 -png '.escapeshellarg($out).' '.escapeshellarg($dir.'/page').' 2>&1', $o, $rc);
$png = glob($dir.'/page*.png')[0] ?? null;
$redLeft = null;
if ($png && $img = imagecreatefrompng($png)) {
    $redLeft = 0;
    for ($x = 305; $x < 395; $x += 5) {
        for ($y = 305; $y < 395; $y += 5) {
            $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));
            if ($c['red'] > 128 && $c['green'] < 100) {
                ++$redLeft;
            }
        }
    }
}
check('image pixels under the region are gone (no red left)', 0 === $redLeft);

// A region on a page the file does not have must fail, not be skipped.
@unlink($out);
$bad = $pdfMethod->invoke($service, $in, $out, new Collection([region(9, 7, 0.1, 0.1, 0.2, 0.2)]));
check('region on a missing page fails and leaves no copy', empty($bad['success']) && !is_file($out));

// ---- 2. Image ------------------------------------------------------------
$src = imagecreatetruecolor(200, 100);
imagefill($src, 0, 0, imagecolorallocate($src, 255, 255, 255));
imagefilledrectangle($src, 50, 20, 99, 59, imagecolorallocate($src, 255, 0, 0));
$imgIn = $dir.'/in.png';
$imgOut = $dir.'/out.png';
imagepng($src, $imgIn);
$imgHash = hash_file('sha256', $imgIn);

// 50/200 = 0.25, 20/100 = 0.2; 50 x 40 pixels.
$r = $imgMethod->invoke($service, $imgIn, $imgOut, new Collection([region(1, 1, 0.25, 0.2, 0.25, 0.4)]));
check('image apply reports success', !empty($r['success']));
check('original image unchanged', $imgHash === hash_file('sha256', $imgIn));
$red = 0;
$outImg = imagecreatefrompng($imgOut);
for ($x = 0; $x < 200; ++$x) {
    for ($y = 0; $y < 100; ++$y) {
        $c = imagecolorsforindex($outImg, imagecolorat($outImg, $x, $y));
        if ($c['red'] > 200 && $c['green'] < 50) {
            ++$red;
        }
    }
}
check('every covered pixel replaced (0 red pixels left)', 0 === $red);
$corner = imagecolorsforindex($outImg, imagecolorat($outImg, 5, 5));
check('pixels outside the region kept', 255 === $corner['red'] && 255 === $corner['green']);

// ---- 3. Coordinate clamping ------------------------------------------------
$n = VisualRedactionService::normaliseCoordinates(['x' => 0.9, 'y' => -0.1, 'width' => 0.5, 'height' => 0.3]);
check('coordinates clamped to the page', null !== $n && abs($n['width'] - 0.1) < 1e-9 && 0.0 === $n['y'] && abs($n['height'] - 0.2) < 1e-9);
$neg = VisualRedactionService::normaliseCoordinates(['x' => 0.5, 'y' => 0.5, 'width' => -0.2, 'height' => -0.1]);
check('rectangle dragged up-left normalised', null !== $neg && abs($neg['x'] - 0.3) < 1e-9 && abs($neg['width'] - 0.2) < 1e-9);
check('region with no area rejected', null === VisualRedactionService::normaliseCoordinates(['x' => 1.2, 'y' => 0.1, 'width' => 0.1, 'height' => 0.1]));

echo $failures ? "\n{$failures} check(s) FAILED\n" : "\nAll checks passed\n";
exit($failures ? 1 : 0);
