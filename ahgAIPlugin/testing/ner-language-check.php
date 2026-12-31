<?php
/**
 * NER language routing check (catalogue#295). No database, no gateway calls:
 *   php atom-ahg-plugins/ahgAIPlugin/testing/ner-language-check.php
 * Exit code 0 = all checks pass.
 */
require __DIR__.'/../lib/Services/NerLanguageRouter.php';

$fails = 0;
$check = function (bool $ok, string $what) use (&$fails) {
    echo ($ok ? 'PASS ' : 'FAIL ').$what."\n";
    $fails += $ok ? 0 : 1;
};
$R = 'ahgNerLanguageRouter';

$en = 'The letter was written in 1923 by the mayor of Pretoria to his brother and describes the floods in the city.';
$af = 'Die brief is in 1923 deur die burgemeester van Pretoria aan sy broer geskryf en dit beskryf die oorstromings in die stad.';
$zu = 'Le ncwadi yabhalwa yinkosi ngesikhathi sempi futhi ichaza ukuthi abantu babehlala kanjani ezweni lakwaZulu.';
$st = 'Lengolo lena le ngotswe ke morena wa Basotho mme le hlalosa hore batho ba ne ba phela jwang naheng ya habo bona.';

// Detection
$check('en' === $R::detect($en), 'English detected');
$check('af' === $R::detect($af), 'Afrikaans detected');
$check('zu' === $R::detect($zu), 'isiZulu detected');
$check('st' === $R::detect($st), 'Sesotho detected');
$check(null === $R::detect('Pretoria 1923'), 'too short: undetected');

// Segmentation: a short title joins the field after it, fields of one language merge
$segs = $R::segment("Brief\n{$af}\n{$af}\n{$en}");
$check(2 === count($segs) && 'af' === $segs[0]['lang'] && str_starts_with($segs[0]['text'], 'Brief'), 'short line joins the next block; same-language lines merge');

// Routes
$check($R::validRoute('/ner/extract') && $R::validRoute('/ner/extract-af'), 'gateway paths accepted');
$check(!$R::validRoute('http://192.168.0.76:5004/ner') && !$R::validRoute('//evil/ner') && !$R::validRoute('/ner/../x'), 'URLs and dot segments refused');

// Service: all languages off = one call, unchanged text, answer passed through
$off = array_fill_keys(array_keys($R::LANGUAGES), ['enabled' => false, 'route' => '/ner/extract', 'model' => '', 'measured' => '']);
$calls = [];
$fake = function (string $path, array $body) use (&$calls) {
    $calls[] = [$path, $body];
    $lang = $body['language'] ?? 'en';

    return ['status' => 200, 'data' => ['entities' => ['PERSON' => ["P-{$lang}"]], 'entities_v2' => [['value' => "P-{$lang}", 'type' => 'PERSON', 'score' => 0.9]]], 'error' => null];
};
$text = "{$en}\n{$zu}";
$res = $R::service($text, 5, ['clean' => true], $off, $fake);
$check(1 === count($calls) && $calls[0] === ['/ner/extract', ['text' => $text, 'clean' => true]], 'all off: one call with the unchanged text');
$check(!isset($res['data']['entities_v2'][0]['language']), 'all off: answer passed through as it is');

// Service: isiZulu on, routed with its model; Afrikaans off stays on the English route
$on = $off;
$on['zu'] = ['enabled' => true, 'route' => '/ner/extract-zu', 'model' => 'zu-ner-v1', 'measured' => ''];
$calls = [];
$res = $R::service("{$en}\n{$zu}\n{$af}", 5, [], $on, $fake);
$check(2 === count($calls), 'isiZulu on: two calls');
$check('/ner/extract' === $calls[0][0] && str_contains($calls[0][1]['text'], 'mayor') && str_contains($calls[0][1]['text'], 'burgemeester') && !isset($calls[0][1]['language']), 'English and switched-off Afrikaans go to the English route');
$check($calls[1] === ['/ner/extract-zu', ['text' => $zu, 'language' => 'zu', 'model' => 'zu-ner-v1']], 'isiZulu text goes to its route with language and model');
$langs = array_column($res['data']['entities_v2'], 'language', 'value');
$check(200 === $res['status'] && ['P-en' => 'en', 'P-zu' => 'zu'] === $langs, 'merged answer records the language of each entity');
$check(['P-en', 'P-zu'] === $res['data']['entities']['PERSON'], 'legacy entity list merged too');

// Legacy answer (no entities_v2) still gets languages
$legacy = fn ($p, $b) => ['status' => 200, 'data' => ['entities' => ['GPE' => ['Ulundi']]], 'error' => null];
$res = $R::service($zu, 5, [], $on, $legacy);
$check([['value' => 'Ulundi', 'type' => 'GPE', 'score' => null, 'language' => 'zu']] === $res['data']['entities_v2'], 'legacy answer converted, language kept');

// A failing routed language fails the call, as a failing English call does
$fail = fn ($p, $b) => isset($b['language']) ? ['status' => 502, 'data' => null, 'error' => 'bad gateway'] : $fake($p, $b);
$res = $R::service("{$en}\n{$zu}", 5, [], $on, $fail);
$check(502 === $res['status'] && str_contains($res['error'], '(zu)'), 'routed failure reported with its language');

echo $fails ? "{$fails} FAILED\n" : "ALL PASS\n";
exit($fails ? 1 : 0);
