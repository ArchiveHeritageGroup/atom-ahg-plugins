<?php
// Which search index ahgDisplayPlugin writes to: index.name from AtoM's search.yml.
// Run: php ahgDisplayPlugin/tests/search_index_name_test.php
require __DIR__.'/../lib/Elasticsearch/DisplayElasticsearchService.php';

$tmp = sys_get_temp_dir().'/ahg-display-index-'.getmypid();
$p = 0; $f = 0;
$check = function (string $name, array $files, ?string $want) use ($tmp, &$p, &$f) {
    @mkdir($tmp, 0700, true);
    exec('rm -rf '.escapeshellarg($tmp).'/*');
    foreach ($files as $path => $text) {
        @mkdir(dirname("$tmp/$path"), 0700, true);
        file_put_contents("$tmp/$path", $text);
    }
    $got = DisplayElasticsearchService::searchYmlIndexName($tmp);
    if ($got === $want) { $p++; } else { $f++; echo "FAIL  $name: got ".var_export($got, true).', want '.var_export($want, true)."\n"; }
};

$check('site file, as on PSIS', ['config/search.yml' => "all:\n  server:\n    host: localhost\n    port: '9200'\n  index:\n    name: archive\n    configuration:\n      settings:\n        index.mapping.total_fields.limit: 3000\n"], 'archive');
$check('blank line after index:, as on RARI', ['config/search.yml' => "all:\n  server:\n    port: 9200\n  index:\n\n    name: atom\n"], 'atom');
$check('quoted name', ['config/search.yml' => "all:\n  index:\n    name: 'my_site'\n"], 'my_site');
$check('no site file: search plugin default', ['plugins/arElasticSearchPlugin/config/search.yml' => "all:\n  index:\n    name: atom\n"], 'atom');
$check('site file wins over the plugin default', ['config/search.yml' => "all:\n  index:\n    name: site\n", 'plugins/arElasticSearchPlugin/config/search.yml' => "all:\n  index:\n    name: atom\n"], 'site');
$check('no file at all', [], null);
exec('rm -rf '.escapeshellarg($tmp));
echo "$p passed, $f failed\n";
exit($f ? 1 : 0);
