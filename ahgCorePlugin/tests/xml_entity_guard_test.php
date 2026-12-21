<?php

/*
 * XmlEntityGuard: a document may not open other files, our own code and AtoM's own schemas still may.
 *   php ahgCorePlugin/tests/xml_entity_guard_test.php
 * No database, no Symfony. Exit code 0 = every check passes.
 */

require __DIR__.'/../lib/Listeners/XmlEntityGuard.php';

$failed = 0;
function check(string $name, bool $ok): void
{
    global $failed;
    echo $ok ? 'PASS ' : 'FAIL ', $name, "\n";
    $failed += $ok ? 0 : 1;
}
function expand(string $xml, int $flags = 0): string
{
    $doc = new DOMDocument();
    $doc->substituteEntities = true;
    $doc->recover = true;
    @$doc->loadXML($xml, $flags);

    return $doc->documentElement ? $doc->documentElement->textContent : '';
}

ini_set('error_log', '/dev/null');
libxml_use_internal_errors(true);
$tmp = sys_get_temp_dir().'/xml-guard-'.getmypid();
$root = $tmp.'/atom';
foreach (['data/xml', 'data/dtd', 'data/xsd'] as $dir) {
    mkdir("{$root}/{$dir}", 0777, true);
}
mkdir("{$tmp}/a b");
file_put_contents("{$tmp}/note.txt", 'OUTSIDE');
file_put_contents("{$tmp}/a b/é 1.xml", '<a>plain</a>');
file_put_contents("{$tmp}/other.dtd", '<!ENTITY e "OUTSIDE">');
file_put_contents("{$root}/data/dtd/t.dtd", '<!ELEMENT a (#PCDATA)><!ENTITY e "FROM-DTD">');
file_put_contents("{$root}/data/xsd/part.xsd", '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:simpleType name="t"><xs:restriction base="xs:string"/></xs:simpleType></xs:schema>');
file_put_contents("{$root}/data/xsd/main.xsd", '<xs:schema xmlns:xs="http://www.w3.org/2001/XMLSchema"><xs:include schemaLocation="http://example.invalid/part.xsd"/><xs:element name="a" type="t"/></xs:schema>');
file_put_contents("{$root}/data/xml/catalog.xml", '<catalog><public publicId="-//T//DTD t//EN" uri="../dtd/t.dtd"/></catalog>');

AhgCore\Listeners\XmlEntityGuard::register($root);

$doc = new DOMDocument();
check('our code opens a file, space and accent in the name', $doc->load("{$tmp}/a b/é 1.xml"));
check('simplexml_load_file still works', 'plain' === (string) simplexml_load_file("{$tmp}/a b/é 1.xml"));
chdir($tmp);
check('relative path', $doc->load('a b/é 1.xml'));
check('text inside the document expands', 'Org' === expand('<!DOCTYPE a [<!ENTITY o "Org">]><a>&o;</a>'));
check('DTD from the AtoM catalogue', 'FROM-DTD' === expand('<!DOCTYPE a PUBLIC "-//T//DTD t//EN" "http://example.invalid/t.dtd"><a>&e;</a>', LIBXML_DTDLOAD));
$doc->loadXML('<a>x</a>');
check('schema and its included part, from the AtoM folder', $doc->schemaValidate("{$root}/data/xsd/main.xsd"));

foreach (["file://{$tmp}/note.txt", "{$tmp}/note.txt", 'note.txt', "FILE://localhost{$tmp}/note.txt", "php://filter/resource={$tmp}/note.txt", "{$root}/../note.txt", 'data:text/plain,OUTSIDE'] as $address) {
    check('refused: '.strtok($address, '/'), false === strpos(expand("<!DOCTYPE a [<!ENTITY x SYSTEM '{$address}'>]><a>&x;</a>"), 'OUTSIDE'));
}
check('refused: a DTD outside AtoM', false === strpos(expand("<!DOCTYPE a SYSTEM 'file://{$tmp}/other.dtd'><a>&e;</a>", LIBXML_DTDLOAD), 'OUTSIDE'));
file_put_contents("{$tmp}/self.xml", "<!DOCTYPE a [<!ENTITY x SYSTEM 'file://{$tmp}/note.txt'>]><a>&x;</a>");
$doc = new DOMDocument();
$doc->substituteEntities = true;
$doc->recover = true;
@$doc->load("{$tmp}/self.xml");
check('refused: named inside a file our code opened', false === strpos($doc->textContent, 'OUTSIDE'));

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
    $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
}
rmdir($tmp);
echo $failed, " failed\n";
exit($failed ? 1 : 0);
