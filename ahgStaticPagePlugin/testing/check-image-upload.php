<?php

/*
 * Offline check for static page image uploads (catalog #317).
 *
 * Runs the real validation and storage code against generated files in a
 * temporary folder. No Symfony, no database, no web server.
 *
 *   php ahgStaticPagePlugin/testing/check-image-upload.php [/path/to/atom-root]
 *
 * The optional AtoM root is used only to load its bundled HTML Purifier and
 * show that an inserted <img> survives the static page purifier settings
 * while a <script> does not. Nothing under that root is written.
 *
 * Exit code 0 = every check passed.
 */

require __DIR__.'/../lib/Services/StaticPageImageService.php';

use AhgStaticPage\Services\StaticPageImageService as S;

$failures = 0;
function check(string $label, bool $ok): void
{
    global $failures;
    echo ($ok ? 'PASS ' : 'FAIL ').$label.PHP_EOL;
    if (!$ok) {
        ++$failures;
    }
}

$work = sys_get_temp_dir().'/sp-img-check-'.bin2hex(random_bytes(4));
$src = $work.'/src';
$store = $work.'/store';
mkdir($src, 0700, true);

function upload(string $path): array
{
    return ['tmp_name' => $path, 'size' => filesize($path), 'error' => UPLOAD_ERR_OK, 'name' => basename($path)];
}

function gdImage(string $path, string $type): void
{
    $im = imagecreatetruecolor(40, 30);
    imagefilledrectangle($im, 0, 0, 39, 29, imagecolorallocate($im, 16, 55, 62));
    switch ($type) {
        case 'png': imagepng($im, $path);
            break;
        case 'jpg': imagejpeg($im, $path);
            break;
        case 'gif': imagegif($im, $path);
            break;
        case 'webp': imagewebp($im, $path);
            break;
    }
    imagedestroy($im);
}

// 1. Good images, every allowed type, stored under a random name.
foreach (['png', 'jpg', 'gif', 'webp'] as $type) {
    $p = "$src/good.$type";
    gdImage($p, $type);
    try {
        $name = S::store(upload($p), $store, false);
        check("good $type accepted, stored as $name", S::isOwnName($name) && is_file("$store/$name") && str_ends_with($name, ".$type"));
    } catch (RuntimeException $e) {
        check("good $type accepted (".$e->getMessage().')', false);
    }
}

// The stored extension comes from the content, not the name.
gdImage("$src/real-png.jpg", 'png');
$name = S::store(upload("$src/real-png.jpg"), $store, false);
check('PNG named .jpg is stored as .png', str_ends_with($name, '.png'));

// Two uploads of the same file get different names.
$a = S::store(upload("$src/good.png"), $store, false);
$b = S::store(upload("$src/good.png"), $store, false);
check('names are random, never reused', $a !== $b);

// 2. Refusals.
function refused(string $label, array $file): void
{
    $r = S::validate($file);
    check("$label refused".($r['ok'] ? '' : ' ('.$r['error'].')'), !$r['ok']);
}

file_put_contents("$src/shell.jpg", "<?php system(\$_GET['c']); ?>\n");
refused('PHP disguised as .jpg', upload("$src/shell.jpg"));

copy("$src/good.jpg", "$src/polyglot.jpg");
file_put_contents("$src/polyglot.jpg", "<?php echo 1; ?>", FILE_APPEND);
refused('valid JPEG with PHP appended', upload("$src/polyglot.jpg"));

file_put_contents("$src/gifjs.gif", "GIF89a/*\x01\x00\x01\x00\x00\x00\x00*/=1;<script>alert(1)</script>");
refused('GIF header with script', upload("$src/gifjs.gif"));

file_put_contents("$src/evil.svg", '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
refused('SVG with script', upload("$src/evil.svg"));
copy("$src/evil.svg", "$src/evil-svg.png");
refused('SVG renamed .png', upload("$src/evil-svg.png"));

file_put_contents("$src/page.html", '<html><body>hi</body></html>');
refused('HTML file', upload("$src/page.html"));

copy("$src/good.png", "$src/big.png");
$fh = fopen("$src/big.png", 'a');
fwrite($fh, str_repeat("\0", S::MAX_BYTES));
fclose($fh);
refused('oversized image (over '.(S::MAX_BYTES / 1048576).' MB)', upload("$src/big.png"));

file_put_contents("$src/empty.png", '');
refused('empty file', upload("$src/empty.png"));

// PNG header claiming 20000 x 20000 pixels (decompression bomb guard).
$ihdr = 'IHDR'.pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0);
file_put_contents("$src/huge.png", "\x89PNG\r\n\x1a\n".pack('N', 13).$ihdr.pack('N', crc32($ihdr)));
refused('image over the pixel limit', upload("$src/huge.png"));

refused('upload error (too big for PHP)', ['tmp_name' => "$src/good.png", 'size' => 1, 'error' => UPLOAD_ERR_INI_SIZE]);
refused('no file', ['tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE]);
refused('missing temp file', ['tmp_name' => "$src/nope.png", 'size' => 1, 'error' => UPLOAD_ERR_OK]);

// 3. Names, list and delete: only our own names, no traversal.
file_put_contents("$store/logo.png", 'logo');                // the site logo shares the folder
file_put_contents("$work/outside.png", 'outside');           // a file above the folder
$bad = [
    '../outside.png', '../../etc/passwd', 'logo.png', 'sp-'.str_repeat('a', 32).'.php',
    'sp-'.str_repeat('a', 32).'.png.php', 'sp-'.str_repeat('a', 32).'.php.png', 'sp-'.str_repeat('A', 32).'.png',
    'sp-'.str_repeat('a', 32).".png\n", 'sp-'.str_repeat('a', 32).'.png/..', '/etc/passwd', 'sp-../../x.png', '',
];
foreach ($bad as $n) {
    check('name '.json_encode($n).' refused', !S::isOwnName($n) && !S::delete($store, $n));
}
check('file above the folder still there', is_file("$work/outside.png"));
check('logo still there', is_file("$store/logo.png"));

$listed = array_column(S::listImages($store), 'name');
check('list shows only stored images (7), not the logo', 7 === count($listed) && !in_array('logo.png', $listed, true));

check('own image deleted', S::delete($store, $a) && !is_file("$store/$a"));
check('deleting it again fails cleanly', !S::delete($store, $a));

try {
    S::randomName('php');
    check('randomName refuses .php', false);
} catch (InvalidArgumentException $e) {
    check('randomName refuses .php', true);
}

// 4. An inserted <img> survives the static page purifier; scripts do not.
$root = $argv[1] ?? '/usr/share/nginx/archive';
$lib = $root.'/vendor/composer/ezyang/htmlpurifier/library/HTMLPurifier.includes.php';
if (is_file($lib)) {
    require $lib;
    $config = HTMLPurifier_Config::createDefault();
    $config->set('Cache.DefinitionImpl', null);
    $config->set('AutoFormat.AutoParagraph', true);
    $config->set('HTML.Doctype', 'XHTML 1.1');
    // The same lists as base AtoM's QubitHtmlPurifier (app.yml htmlpurifier_enabled).
    $config->set('HTML.Allowed', 'div,span,p,h1,h2,h3,h4,h5,h6,strong,em,abbr[title],acronym,address,blockquote,cite,code,pre,br,a[href],img[src],ul,ol,li,dl,dt,dd,table,tr,td,th,tbody,thead,tfoot,col,colgroup,caption,b,i,tt,sub,sup,big,small,hr');
    $config->set('HTML.AllowedAttributes', 'class,title,src,href');
    // Base's own list draws "required attribute" notices from the library
    // (table summary, img alt); they are base behaviour, so keep them quiet here.
    set_error_handler(function () { return true; }, E_USER_WARNING);
    $purifier = new HTMLPurifier($config);
    $url = S::DEFAULT_ALIAS.'/'.$b;
    $in = '<p>Hello</p><img src="'.$url.'" alt="Reading room" class="img-fluid"><script>alert(1)</script><img src="x" onerror="alert(2)">';
    $out = $purifier->purify($in);
    restore_error_handler();
    check('purifier keeps the inserted <img src>', false !== strpos($out, 'src="'.$url.'"'));
    check('purifier removes <script>', false === stripos($out, '<script') && false === strpos($out, 'alert(1)'));
    check('purifier removes onerror', false === stripos($out, 'onerror'));
    echo '     purified: '.$out.PHP_EOL;
} else {
    echo "SKIP purifier check (no HTML Purifier under $root)".PHP_EOL;
}

// Clean up.
exec('rm -rf '.escapeshellarg($work));

echo PHP_EOL.(0 === $failures ? 'All checks passed.' : "$failures check(s) failed.").PHP_EOL;
exit(0 === $failures ? 0 : 1);
