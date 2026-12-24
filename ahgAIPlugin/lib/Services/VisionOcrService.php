<?php

/**
 * VisionOcrService - OCR by a vision model that reads the page image, with
 * Tesseract kept as an independent cross-check (atom-ahg-plugins#194, the PSIS
 * twin of heratio#1522).
 *
 * Measured on the Brenthurst Library cuttings (October 2026): Tesseract alone
 * gave 89% real words, the vision model 95%, without the fluent rewrites of an
 * LLM post-corrector. Tesseract's words are never the text in vision mode;
 * they are the yardstick each strip is checked against.
 *
 *   1. The page is cut into strips of about 1,200 px at the whitest row near
 *      each cut, so no line of text is split.
 *   2. Each strip is read through the AHG AI gateway (Ollama chat passthrough,
 *      temperature 0) with a prompt that forbids correcting, modernising or
 *      completing words. Never a direct GPU node.
 *   3. Each reading is checked against Tesseract's words in the same strip:
 *      much shorter, repeating itself, sharing under half of Tesseract's long
 *      words, or dropping a line Tesseract found. A strip that fails is read
 *      again by the larger fallback model; one that fails both is kept, and
 *      flagged in ahg_ai_ocr_strip for a person to check (never silently
 *      accepted).
 *   4. Text the model adds that is not on the page (a bare role label, remarks
 *      such as "[Top of image is cut off]") is removed; real bracketed text on
 *      the page, such as a byline, stays.
 *
 * The engine is chosen in ahg_ai_settings (feature 'ocr', key 'engine'):
 * 'tesseract' (the default, unchanged for existing sites) or 'vision'. In vision
 * mode the Tesseract text is kept whenever the vision read cannot run: no
 * gateway key, outside GPU hours (06:00-18:00 SAST), a record excluded from AI
 * processing (catalogue#334), or a gateway failure.
 *
 * ponytail: strips are cut with GD at full resolution; a very large master
 * (over ~8,000 px a side) needs a matching PHP memory_limit. Scale the page
 * first if that bites.
 */

namespace AhgAIPlugin\Services;

use Illuminate\Database\Capsule\Manager as DB;

class VisionOcrService
{
    public const ENGINE_TESSERACT = 'tesseract';
    public const ENGINE_VISION = 'vision';

    public const DEFAULT_MODEL = 'qwen2.5vl:7b';
    public const DEFAULT_FALLBACK_MODEL = 'qwen3.6:27b';
    public const DEFAULT_TIMEOUT = 300;

    public const STRIP_HEIGHT = 1200;

    public const PROMPT = <<<'TXT'
Transcribe all the text in this image exactly as printed, line by line.
Rules:
- Copy every word as it appears, including spelling that looks old, foreign or wrong. Do not correct, modernise or standardise anything.
- Do not complete words that are cut off at the edge of the image; copy only the visible letters.
- Keep the original line breaks. Do not add headings, labels, commentary, notes or explanations.
- If there is no text, reply with nothing.
TXT;

    /** @var callable|null fn(string, string): ?string - for the check script */
    private $reader;

    /** @var array<string, string>|null */
    private ?array $settings = null;

    public function __construct(?callable $reader = null, ?array $settings = null)
    {
        $this->reader = $reader;
        $this->settings = $settings;
    }

    /** An 'ocr' setting from ahg_ai_settings, or the default. */
    public function setting(string $key, string $default = ''): string
    {
        if (null === $this->settings) {
            $this->settings = [];

            try {
                $this->settings = DB::table('ahg_ai_settings')->where('feature', 'ocr')->pluck('setting_value', 'setting_key')->all();
            } catch (\Throwable $e) {
                // no settings table yet: defaults apply
            }
        }
        $v = $this->settings[$key] ?? null;

        return null === $v || '' === (string) $v ? $default : (string) $v;
    }

    public function engine(): string
    {
        return self::ENGINE_VISION === $this->setting('engine') ? self::ENGINE_VISION : self::ENGINE_TESSERACT;
    }

    /** True when the gateway has a key (or a test reader is set). */
    public function available(): bool
    {
        return null !== $this->reader || \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->isConfigured();
    }

    /**
     * OCR one image file with the configured engine. Tesseract always runs: in
     * tesseract mode it is the text, in vision mode it is the cross-check and
     * the fallback.
     *
     * @return array{text: string, engine: string, model: ?string, strips: list<array>, flagged: int, note: ?string}
     */
    public function ocrFile(string $imagePath, ?int $objectId = null): array
    {
        $tess = $this->tesseract($imagePath);
        $out = ['text' => $tess['text'], 'engine' => self::ENGINE_TESSERACT, 'model' => null, 'strips' => [], 'flagged' => 0, 'note' => null];
        if (self::ENGINE_VISION !== $this->engine()) {
            return $out;
        }
        if ($objectId && \AtomFramework\Services\AI\AiExclusionService::isExcluded($objectId)) {
            $out['note'] = 'record excluded from AI processing: Tesseract text kept';
        } elseif (!PageClassifier::gpuHours()) {
            $out['note'] = 'outside GPU hours (06:00-18:00 SAST): Tesseract text kept';
        } elseif (!$this->available()) {
            $out['note'] = 'no AI gateway key: Tesseract text kept';
        }
        if ($out['note']) {
            return $out;
        }

        $read = $this->read($imagePath, $tess['words']);
        if (!$read['success']) {
            $out['note'] = 'vision read failed (' . ($read['error'] ?? 'no text') . '): Tesseract text kept';

            return $out;
        }

        return ['text' => $read['text'], 'engine' => self::ENGINE_VISION, 'model' => $read['model'], 'strips' => $read['strips'],
            'flagged' => count(array_filter($read['strips'], fn ($s) => $s['flagged'])), 'note' => null];
    }

    /**
     * Read one page image with the vision model, strip by strip.
     *
     * @param list<array{text: string, x: int, y: int, width: int, height: int}> $tesseractWords
     *
     * @return array{success: bool, text: string, model: string, strips: list<array{y0: int, y1: int, model: string, flagged: bool, reasons: list<string>, text: string, tesseract: string}>, error: ?string}
     */
    public function read(string $imagePath, array $tesseractWords = []): array
    {
        $model = $this->setting('vision_model', self::DEFAULT_MODEL);
        $fallback = $this->setting('vision_fallback_model', self::DEFAULT_FALLBACK_MODEL);
        $out = ['success' => false, 'text' => '', 'model' => $model, 'strips' => [], 'error' => null];

        try {
            $strips = $this->strips($imagePath);
        } catch (\Throwable $e) {
            $out['error'] = 'image_unreadable: ' . $e->getMessage();

            return $out;
        }

        $texts = [];
        $answered = 0;
        foreach ($strips as [$y0, $y1, $png]) {
            $tess = self::tesseractText($tesseractWords, $y0, $y1);
            $raw = $this->ask($model, $png);
            $answered += null === $raw ? 0 : 1;
            $text = $this->clean((string) $raw);
            $reasons = $this->problems($text, $tess);
            $used = $model;
            if ($reasons && $fallback !== $model) {
                $second = $this->clean((string) $this->ask($fallback, $png));
                $secondReasons = $this->problems($second, $tess);
                if (!$secondReasons) {
                    [$text, $reasons, $used] = [$second, [], $fallback];
                } elseif (mb_strlen($second) > mb_strlen($text)) {
                    [$text, $used] = [$second, $fallback];
                }
            }
            $texts[] = $text;
            $out['strips'][] = ['y0' => $y0, 'y1' => $y1, 'model' => $used, 'flagged' => (bool) $reasons, 'reasons' => $reasons, 'text' => $text, 'tesseract' => $tess];
        }

        $out['text'] = trim(implode("\n", array_filter($texts, fn ($t) => '' !== $t)));
        // A page the gateway never answered is a failure, not a blank page.
        if (0 === $answered && $strips) {
            $out['error'] = 'gateway did not answer';

            return $out;
        }
        $out['success'] = '' !== $out['text'] || [] === $tesseractWords;

        return $out;
    }

    /**
     * Why a reading looks wrong against Tesseract's text for the same strip;
     * empty when it passes.
     *
     * @return list<string> much_shorter, repeats_itself, shares_few_words, dropped_line
     */
    public function problems(string $vision, string $tesseract): array
    {
        $reasons = [];
        $tessLen = mb_strlen(trim($tesseract));
        if ($tessLen > 40 && mb_strlen(trim($vision)) < $tessLen * 0.5) {
            $reasons[] = 'much_shorter';
        }
        $lines = array_count_values(array_filter(array_map('trim', explode("\n", $vision)), fn ($l) => mb_strlen($l) > 10));
        if ($lines && max($lines) >= 3) {
            $reasons[] = 'repeats_itself';
        }

        $visionWords = array_flip(self::words($vision));
        $long = array_values(array_unique(array_filter(self::words($tesseract), fn ($w) => mb_strlen($w) >= 6)));
        if (count($long) >= 5) {
            $shared = count(array_filter($long, fn ($w) => isset($visionWords[$w])));
            if ($shared / count($long) < 0.5) {
                $reasons[] = 'shares_few_words';
            }
        }
        foreach (explode("\n", $tesseract) as $line) {
            $real = array_filter(self::words($line), fn ($w) => mb_strlen($w) >= 3);
            if (count($real) >= 3 && count(array_filter($real, fn ($w) => isset($visionWords[$w]))) < count($real) / 2) {
                $reasons[] = 'dropped_line';

                break;
            }
        }

        return $reasons;
    }

    /** Remove what the model adds that is not on the page. */
    public function clean(string $text): string
    {
        $text = (string) preg_replace('/^\s*(system|assistant|user)\s*$/mi', '', $text);
        // Bracketed remarks about the image, not bracketed text on the page
        // (a byline such as "[By Telegraph.-From Our Special Correspondent.]" stays).
        $text = (string) preg_replace('/\[[^\]\n]*\b(image|cut off|cropped|illegible|unclear|blurr(y|ed)|no text|not visible|text continues|top of|bottom of)\b[^\]\n]*\]/i', '', $text);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }

    /**
     * Run Tesseract once on an image: its plain text (exactly what the OCR job
     * stored before #194) and its words with positions (TSV). Empty when the
     * binary is missing. tesseract_lang ('eng+afr' etc.) is passed only when set.
     *
     * @return array{text: string, words: list<array{text: string, x: int, y: int, width: int, height: int}>}
     */
    public function tesseract(string $imagePath): array
    {
        $lang = preg_replace('/[^A-Za-z0-9_+]/', '', $this->setting('tesseract_lang'));
        $tmp = tempnam(sys_get_temp_dir(), 'ocr_');
        exec('tesseract ' . escapeshellarg($imagePath) . ' ' . escapeshellarg($tmp) . ($lang ? ' -l ' . escapeshellarg($lang) : '') . ' txt tsv 2>/dev/null');
        $txt = is_file($tmp . '.txt') ? (string) file_get_contents($tmp . '.txt') : '';
        $tsv = is_file($tmp . '.tsv') ? (string) file_get_contents($tmp . '.tsv') : '';
        @unlink($tmp . '.txt');
        @unlink($tmp . '.tsv');
        @unlink($tmp);

        return ['text' => $txt, 'words' => self::parseTsv($tsv)['words']];
    }

    /**
     * Tesseract TSV: words (level 5) with boxes, and the text line by line.
     *
     * @return array{text: string, words: list<array{text: string, x: int, y: int, width: int, height: int}>}
     */
    public static function parseTsv(string $tsv): array
    {
        $words = [];
        $lines = [];
        foreach (preg_split('/\R/', $tsv) as $i => $row) {
            $c = explode("\t", $row);
            if (0 === $i || count($c) < 12 || '5' !== $c[0] || '' === trim($c[11])) {
                continue;
            }
            $words[] = ['text' => $c[11], 'x' => (int) $c[6], 'y' => (int) $c[7], 'width' => (int) $c[8], 'height' => (int) $c[9]];
            $lines["{$c[1]}.{$c[2]}.{$c[3]}.{$c[4]}"][] = $c[11];
        }

        return ['text' => implode("\n", array_map(fn ($l) => implode(' ', $l), $lines)), 'words' => $words];
    }

    /** Tesseract's words inside a strip, as lines (words sharing a row). */
    public static function tesseractText(array $words, int $y0, int $y1): string
    {
        $rows = [];
        foreach ($words as $w) {
            $cy = (int) ($w['y'] ?? 0) + intdiv((int) ($w['height'] ?? 0), 2);
            if ($cy >= $y0 && $cy < $y1 && '' !== trim((string) ($w['text'] ?? ''))) {
                $rows[intdiv($cy, 12)][(int) ($w['x'] ?? 0)] = (string) $w['text'];
            }
        }
        ksort($rows);

        return implode("\n", array_map(function ($r) {
            ksort($r);

            return implode(' ', $r);
        }, $rows));
    }

    /**
     * Write a vision run's strips to ahg_ai_ocr_strip: every strip with its model,
     * and for a flagged strip its reasons and both readings, open for review.
     */
    public static function logRun(int $objectId, ?int $digitalObjectId, array $result): void
    {
        if (self::ENGINE_VISION !== ($result['engine'] ?? null) || !$result['strips']) {
            return;
        }

        try {
            $now = date('Y-m-d H:i:s');
            $run = bin2hex(random_bytes(8));
            foreach ($result['strips'] as $i => $s) {
                DB::table('ahg_ai_ocr_strip')->insert([
                    'run_id' => $run, 'object_id' => $objectId, 'digital_object_id' => $digitalObjectId, 'strip_no' => $i + 1,
                    'y0' => $s['y0'], 'y1' => $s['y1'], 'model' => mb_substr((string) $s['model'], 0, 100),
                    'flagged' => $s['flagged'] ? 1 : 0, 'reasons' => implode(',', $s['reasons']) ?: null,
                    'vision_text' => $s['flagged'] ? $s['text'] : null, 'tesseract_text' => $s['flagged'] ? $s['tesseract'] : null,
                    'status' => $s['flagged'] ? 'open' : 'passed', 'created_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            // The OCR text is still stored; the log table may not be installed yet.
            \class_exists('AhgCore\\Core\\AhgLog') && \AhgCore\Core\AhgLog::swallowed($e, basename(__FILE__) . ':' . __LINE__);
        }
    }

    /** @return list<string> lower-case alphabetic words */
    private static function words(string $text): array
    {
        preg_match_all('/\p{L}+/u', mb_strtolower($text), $m);

        return $m[0];
    }

    /**
     * Cut the page into strips at the whitest row near every STRIP_HEIGHT.
     *
     * @return list<array{0: int, 1: int, 2: string}> [y0, y1, base64 PNG]
     */
    private function strips(string $path): array
    {
        $img = $this->load($path);
        $w = imagesx($img);
        $h = imagesy($img);

        // Row brightness on a narrow copy is enough to find the gaps between lines.
        $pw = min(400, $w);
        $probe = $pw < $w ? imagescale($img, $pw, $h) : $img;

        $cuts = [0];
        while ($h - end($cuts) > (int) (self::STRIP_HEIGHT * 1.2)) {
            $from = end($cuts) + (int) (self::STRIP_HEIGHT * 0.8);
            $to = min($h - 1, end($cuts) + (int) (self::STRIP_HEIGHT * 1.2));
            $best = $from;
            $bestValue = -1.0;
            for ($y = $from; $y <= $to; $y += 2) {
                $sum = 0;
                for ($x = 0; $x < $pw; ++$x) {
                    $c = imagecolorat($probe, $x, $y);
                    $sum += (($c >> 16) & 0xFF) + (($c >> 8) & 0xFF) + ($c & 0xFF);
                }
                if ($sum > $bestValue) {
                    [$best, $bestValue] = [$y, $sum];
                }
            }
            $cuts[] = $best;
        }
        $cuts[] = $h;

        $out = [];
        for ($i = 0; $i < count($cuts) - 1; ++$i) {
            $strip = imagecrop($img, ['x' => 0, 'y' => $cuts[$i], 'width' => $w, 'height' => $cuts[$i + 1] - $cuts[$i]]);
            ob_start();
            imagepng($strip);
            $out[] = [$cuts[$i], $cuts[$i + 1], base64_encode((string) ob_get_clean())];
        }

        return $out;
    }

    /** A truecolour GD image of the first page; TIFF, JP2 and the like go through ImageMagick first. */
    private function load(string $path): \GdImage
    {
        $img = @imagecreatefromstring((string) @file_get_contents($path));
        if (!$img) {
            $tmp = tempnam(sys_get_temp_dir(), 'ocrpng_') . '.png';
            exec('convert ' . escapeshellarg($path . '[0]') . ' -alpha remove ' . escapeshellarg('png:' . $tmp) . ' 2>/dev/null');
            $img = is_file($tmp) ? @imagecreatefrompng($tmp) : false;
            @unlink($tmp);
        }
        if (!$img) {
            throw new \RuntimeException('cannot read image');
        }
        imagepalettetotruecolor($img);

        return $img;
    }

    private function ask(string $model, string $pngBase64): ?string
    {
        if (null !== $this->reader) {
            return ($this->reader)($model, $pngBase64);
        }
        $r = \AtomFramework\Services\AI\AiGatewayClient::fromSettings()->chat(
            [['role' => 'user', 'content' => self::PROMPT, 'images' => [$pngBase64]]],
            ['model' => $model, 'temperature' => 0, 'timeout' => (int) $this->setting('vision_timeout', (string) self::DEFAULT_TIMEOUT)]
        );
        // chat() reports an empty answer as a failure; for a blank strip that is the right answer.
        if (null === ($r['raw'] ?? null)) {
            return null;
        }

        return (string) ($r['text'] ?? '');
    }
}
