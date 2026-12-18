#!/usr/bin/env python3
# AGPL-3.0-or-later - The Archive and Heritage Digital Commons Group (Pty) Ltd
"""Replace a PDF's invisible text layer with a position-less transcript and emit PDF/A-2b.

    rebuild_text_layer.py --input in.pdf --transcript text.txt --output out.pdf
                          [--tsv-dir DIR] [--dpi 300] [--lang eng] [--work-dir DIR]

The transcript is UTF-8, with one form feed between pages. A page may be split into regions with
marker lines in page pixels: "--- region at LEFT TOP WIDTH HEIGHT". Without markers the page is one
region. --tsv-dir takes existing Tesseract TSVs named 0001.tsv, 0002.tsv; otherwise pages are
rendered and read here. The source is only ever read, and an existing output path is refused.
"""
import argparse
import collections
import csv
import difflib
import html
import os
import re
import subprocess
import sys
import tempfile
import unicodedata
from pathlib import Path

import ocrmypdf
import pikepdf
from ocrmypdf.font import MultiFontManager
from ocrmypdf.fpdf_renderer import Fpdf2PdfRenderer
from ocrmypdf.hocrtransform.hocr_parser import HocrParser
from ocrmypdf.pdfa import file_claims_pdfa

ANCHOR_MIN = 0.3  # below this share of matched words, Tesseract's boxes are not worth anchoring to
NEVER_LINEARIZE_MB = '999999'  # linearising 3-5 GB files leaves a table Poppler rejects
REGION = re.compile(r'^--- region at (\d+) (\d+) (\d+) (\d+)[ \t]*$', re.M)
SHOW_OPS = {'Tj', 'TJ', "'", '"'}


class RebuildError(Exception):
    pass


def norm(word):
    return re.sub(r'[^a-z0-9]', '', word.lower())


def clean(text):
    """Drop control characters, which are not legal in the hOCR XML. Keeps newlines."""
    return ''.join(c for c in text if c == '\n' or unicodedata.category(c) != 'Cc')


def char_counts(text):
    return collections.Counter(c for c in unicodedata.normalize('NFKC', text).casefold() if c.isalnum())


def read_transcript(path, page_count):
    pages = Path(path).read_text(encoding='utf-8').split('\f')
    if len(pages) == page_count + 1 and not pages[-1].strip():
        pages.pop()  # a trailing form feed, as pdftotext writes
    if len(pages) != page_count:
        raise RebuildError(f'transcript has {len(pages)} pages, the PDF has {page_count}')
    return pages


def regions_for(page_text, width, height):
    """[(box, text)] for one page. Text before the first marker belongs to the whole page."""
    parts = REGION.split(page_text)
    out = [((0, 0, width, height), clean(parts[0]))] if parts[0].strip() else []
    for i in range(1, len(parts), 5):
        x, y, w, h = map(int, parts[i:i + 4])
        if w <= 0 or h <= 0 or x + w > width or y + h > height:
            raise RebuildError(f'region {x} {y} {w} {h} is outside the {width}x{height} page')
        out.append(((x, y, w, h), clean(parts[i + 4])))
    return out


def tess_words(tsv):
    """(width, height, [(left, top, right, bottom, text, line key)]) in Tesseract's order."""
    with open(tsv, encoding='utf-8', newline='') as handle:
        rows = list(csv.DictReader(handle, delimiter='\t', quoting=csv.QUOTE_NONE))
    page = next(r for r in rows if r['level'] == '1')
    words = [
        (int(r['left']), int(r['top']), int(r['left']) + int(r['width']), int(r['top']) + int(r['height']),
         r['text'], (r['block_num'], r['par_num'], r['line_num']))
        for r in rows if r['level'] == '5' and (r.get('text') or '').strip()
    ]
    return int(page['width']), int(page['height']), words


def spread(tokens, bbox, key):
    """Share a box between tokens left to right, by character count."""
    left, top, right, bottom = bbox
    total = sum(len(t) + 1 for t in tokens) or 1
    out, used = [], 0
    for token in tokens:
        start = left + (right - left) * used / total
        used += len(token) + 1
        end = left + (right - left) * (used - 1) / total
        out.append((token, (int(start), top, max(int(end), int(start) + 1), bottom), key))
    return out


def even_layout(box, text):
    """Lay lines evenly down a region, each only as tall as its text across the region width."""
    x, y, w, h = box
    lines = [line.split() for line in text.splitlines() if line.split()]
    share = h / max(len(lines), 1)
    out = []
    for i, tokens in enumerate(lines):
        line_h = max(1, min(share * 0.9, w / (0.55 * max(len(' '.join(tokens)), 1))))
        top = int(y + i * share + (share - line_h) / 2)
        out += spread(tokens, (x, top, x + w, max(int(top + line_h), top + 1)), ('even', i))
    return out


def place(box, tess, text):
    """Give every transcript token a box: [(token, (l, t, r, b), line key)]."""
    x, y, w, h = box
    tokens = text.split()
    if not tokens:
        return []
    inside = [t for t in tess
              if x - 10 <= (t[0] + t[2]) / 2 <= x + w + 10 and y - 10 <= (t[1] + t[3]) / 2 <= y + h + 10]
    # Page block order can put a body before its headings, so sort top to bottom by line first.
    tops = {}
    for t in inside:
        tops.setdefault(t[5], []).append(t[1])
    inside.sort(key=lambda t: (sorted(tops[t[5]])[len(tops[t[5]]) // 2], t[5], t[0]))
    matcher = difflib.SequenceMatcher(None, [norm(t[4]) for t in inside], [norm(t) for t in tokens], autojunk=False)
    if sum(b.size for b in matcher.get_matching_blocks()) < ANCHOR_MIN * len(tokens):
        return even_layout(box, text)

    owner = [0] * len(tokens)  # index into inside, or -1-k into extra
    extra = []  # synthetic boxes for whole lines Tesseract never saw
    for op, i1, i2, j1, j2 in matcher.get_opcodes():
        if op == 'equal':
            for k in range(j2 - j1):
                owner[j1 + k] = i1 + k
        elif op == 'replace':  # share the garbage boxes by character count
            box_chars = [max(len(inside[i][4]), 1) for i in range(i1, i2)]
            tok_chars = [max(len(t), 1) for t in tokens[j1:j2]]
            used = 0
            for k, n in enumerate(tok_chars):
                mid = (used + n / 2) / sum(tok_chars) * sum(box_chars)
                used += n
                seen, i = 0, i1
                while i < i2 - 1 and seen + box_chars[i - i1] < mid:
                    seen += box_chars[i - i1]
                    i += 1
                owner[j1 + k] = i
        elif op == 'insert':
            prev = inside[i1 - 1] if i1 else None
            nxt = inside[i1] if i1 < len(inside) else None
            gap_top = prev[3] if prev else y
            gap_bottom = nxt[1] if nxt else y + h
            line_h = (prev or nxt)[3] - (prev or nxt)[1]
            if j2 - j1 >= 3 and gap_bottom - gap_top > 0.6 * line_h:
                # One line tall, next to its neighbour: a box filling the gap gives a huge font.
                band_top = gap_top if prev else max(gap_top, gap_bottom - line_h)
                band_bottom = min(gap_bottom, band_top + line_h)
                extra.append((x, band_top, x + w, band_bottom, '', ('gap', len(extra))))
                for k in range(j1, j2):
                    owner[k] = -len(extra)
            else:
                for k in range(j1, j2):
                    owner[k] = max(i1 - 1, 0)

    out, k = [], 0
    while k < len(tokens):  # tokens sharing one box split it left to right
        j = k
        while j + 1 < len(tokens) and owner[j + 1] == owner[k]:
            j += 1
        target = inside[owner[k]] if owner[k] >= 0 else extra[-1 - owner[k]]
        out += spread(tokens[k:j + 1], target[:4], target[5])
        k = j + 1
    return out


def fit_line(words, width, height):
    """Clip a line to the page and hold its height to what its text needs.

    The fpdf2 renderer silently drops a line whose box is about 10x too tall for its text, but only
    checks boxes taller than they are wide, so height never exceeds width. A wide box that is still
    far too tall gets a huge font whose overlapping glyphs Poppler discards, so height is also held
    to twice the natural height of the text (glyphs are about 0.55 em wide).
    """
    fitted = []
    for token, (left, top, right, bottom), key in words:
        left = min(max(left, 0), width - 1)
        top = min(max(top, 0), height - 1)
        fitted.append((token, (left, top, max(min(right, width), left + 1), max(min(bottom, height), top + 1)), key))
    line_w = max(w[1][2] for w in fitted) - min(w[1][0] for w in fitted)
    top = min(w[1][1] for w in fitted)
    bottom = max(w[1][3] for w in fitted)
    chars = sum(len(w[0]) + 1 for w in fitted) - 1
    limit = max(1, min(line_w, int(2 * line_w / (0.55 * max(chars, 1)))))
    if bottom - top <= limit:
        return fitted
    new_top = top + (bottom - top - limit) // 2
    new_bottom = new_top + limit
    return [(t, (b[0], new_top, b[2], new_bottom), k) for t, b, k in fitted]


def build_hocr(width, height, dpi, regions):
    body, word_id = [], 0
    for r, words in enumerate(regions, 1):
        lines = []
        for word in words:
            if not lines or lines[-1][0] != word[2]:
                lines.append((word[2], []))
            lines[-1][1].append(word)
        if not lines:
            continue
        body.append(f"<p class='ocr_par' id='par_{r}'>")
        for n, (_, line_words) in enumerate(lines):
            line_words = fit_line(line_words, width, height)
            bbox = (min(w[1][0] for w in line_words), min(w[1][1] for w in line_words),
                    max(w[1][2] for w in line_words), max(w[1][3] for w in line_words))
            body.append(f"<span class='ocr_line' id='line_{r}_{n}' "
                        f"title='bbox {bbox[0]} {bbox[1]} {bbox[2]} {bbox[3]}; baseline 0 0'>")
            for token, b, _ in line_words:
                word_id += 1
                body.append(f"<span class='ocrx_word' id='word_{word_id}' "
                            f"title='bbox {b[0]} {b[1]} {b[2]} {b[3]}; x_wconf 90'>{html.escape(token)}</span> ")
            body.append('</span>')
        body.append('</p>')
    return ('<?xml version="1.0" encoding="UTF-8"?>\n'
            '<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="en" lang="en"><head><title></title>'
            '<meta http-equiv="Content-Type" content="text/html;charset=utf-8"/></head><body>'
            f"<div class='ocr_page' id='page_1' title='bbox 0 0 {width} {height}; ppageno 0; "
            f"scan_res {dpi} {dpi}'>" + '\n'.join(body) + '</div></body></html>')


def strip_stream(pdf, holder, resources, mode, seen):
    """Remove invisible (Tr 3) text from a content stream and the forms it draws. Returns new bytes or None."""
    instructions = pikepdf.parse_content_stream(holder)
    stack, out, changed, hidden, shown = [], [], False, False, False
    for operands, operator in instructions:
        op = str(operator)
        if op == 'q':
            stack.append(mode)
        elif op == 'Q' and stack:
            mode = stack.pop()
        elif op == 'Tr':
            mode = int(operands[0])
        elif op == 'BT':
            hidden, shown = False, False
        elif op == 'Do' and resources is not None and '/XObject' in resources:
            xobj = resources.XObject.get(str(operands[0]))
            if xobj is not None and xobj.get('/Subtype') == pikepdf.Name.Form:
                strip_form(pdf, xobj, resources, mode, seen)
        if op in SHOW_OPS:
            hidden, shown = hidden or mode == 3, shown or mode != 3
            if hidden and shown:  # removing a show op would move the visible text after it
                raise RebuildError('a text block mixes visible and invisible text; refusing to guess')
            if mode == 3:
                changed = True
                if op == "'":
                    out.append(([], pikepdf.Operator('T*')))
                elif op == '"':
                    out += [([operands[0]], pikepdf.Operator('Tw')), ([operands[1]], pikepdf.Operator('Tc')),
                            ([], pikepdf.Operator('T*'))]
                continue
        out.append((operands, operator))
    return pikepdf.unparse_content_stream(out) if changed else None


def strip_form(pdf, form, parent_resources, mode, seen):
    key = form.objgen
    if key in seen:
        if seen[key] != mode:
            raise RebuildError('a form is drawn in both visible and invisible text modes')
        return
    seen[key] = mode
    resources = form.get('/Resources', parent_resources)
    data = strip_stream(pdf, form, resources, mode, seen)
    if data is not None:
        form.write(data)


def strip_text_layer(source, target):
    seen = {}
    with pikepdf.open(source) as pdf:
        for page in pdf.pages:
            data = strip_stream(pdf, page, page.obj.get('/Resources'), 0, seen)
            if data is not None:
                page.obj.Contents = pdf.make_stream(data)
        pdf.save(target, linearize=False)


def page_boxes(pdf_path):
    """Displayed (width, height) in points for each page. qpdf overlays onto the trim box."""
    sizes = []
    with pikepdf.open(pdf_path) as pdf:
        for number, page in enumerate(pdf.pages, 1):
            crop = [float(v) for v in page.cropbox]
            if [float(v) for v in page.trimbox] != crop:
                raise RebuildError(f'page {number}: TrimBox differs from CropBox, the overlay would misplace text')
            w, h = crop[2] - crop[0], crop[3] - crop[1]
            sizes.append((h, w) if int(page.obj.get('/Rotate', 0)) % 180 else (w, h))
    return sizes


def run(*cmd, env=None):
    done = subprocess.run(cmd, capture_output=True, text=True, env=env)
    if done.returncode:
        raise RebuildError(f'{cmd[0]} failed: {done.stderr.strip()[-400:]}')
    return done.stdout


def make_tsv(pdf, number, dpi, lang, work):
    base = work / f'{number:04d}'
    run('pdftoppm', '-r', str(dpi), '-cropbox', '-gray', '-png', '-singlefile',
        '-f', str(number), '-l', str(number), str(pdf), str(base))
    run('tesseract', f'{base}.png', str(base), '--dpi', str(dpi), '-l', lang, 'tsv',
        env={**os.environ, 'OMP_THREAD_LIMIT': '1'})
    os.unlink(f'{base}.png')
    return f'{base}.tsv'


def page_texts(pdf):
    return run('pdftotext', '-enc', 'UTF-8', str(pdf), '-').split('\f')


def build(args, output, work):
    stripped = work / 'stripped.pdf'
    strip_text_layer(args.input, stripped)
    sizes = page_boxes(stripped)
    pages = read_transcript(args.transcript, len(sizes))
    baseline = page_texts(stripped)  # any real, visible text the document keeps

    fonts = MultiFontManager(Path(ocrmypdf.__file__).parent / 'data')
    text_pdf = pikepdf.new()
    for number, (page_text, (w_pt, h_pt)) in enumerate(zip(pages, sizes), 1):
        tsv = Path(args.tsv_dir) / f'{number:04d}.tsv' if args.tsv_dir else make_tsv(stripped, number, args.dpi, args.lang, work)
        width, height, tess = tess_words(tsv)
        if abs(width / height - w_pt / h_pt) > 0.02 * (w_pt / h_pt):
            raise RebuildError(f'page {number}: TSV shape {width}x{height} does not match the page')
        dpi = width * 72 / w_pt
        regions = [place(box, tess, text) for box, text in regions_for(page_text, width, height)]
        hocr_path = work / f'{number:04d}.hocr'
        hocr_path.write_text(build_hocr(width, height, dpi, regions), encoding='utf-8')
        layer = work / f'{number:04d}.pdf'
        Fpdf2PdfRenderer(page=HocrParser(hocr_path).parse(), dpi=dpi, multi_font_manager=fonts,
                         invisible_text=True).render(layer)
        with pikepdf.open(layer) as single:
            text_pdf.pages.extend(single.pages)
    text_path = work / 'text.pdf'
    text_pdf.save(text_path)
    text_pdf.close()

    merged = work / 'merged.pdf'
    run('qpdf', str(stripped), '--overlay', str(text_path), '--', str(merged))
    run(sys.executable, '-m', 'ocrmypdf', '--skip-text', '--ocr-engine', 'none', '--optimize', '0',
        '--fast-web-view', NEVER_LINEARIZE_MB, '--output-type', 'pdfa-2', '--quiet', str(merged), str(output),
        env={**os.environ, 'TMPDIR': str(work)})
    verify(output, pages, baseline)


def verify(output, pages, baseline):
    """Fail unless each page's new text is exactly the transcript, so a dropped line cannot pass."""
    claim = file_claims_pdfa(output)
    if not claim['pass'] or claim['output'] != 'pdfa' or claim['conformance'].lower() != 'pdf/a-2b':
        raise RebuildError(f'output is not PDF/A-2b: {claim["conformance"]}')
    with pikepdf.open(output) as pdf:
        if pdf.is_linearized:
            raise RebuildError('output is linearised')
        if len(pdf.pages) != len(pages):
            raise RebuildError('page count changed')
    run('qpdf', '--show-xref', str(output))  # structure only: --check decodes every image
    final = page_texts(output)
    for number, page_text in enumerate(pages, 1):
        want = char_counts(REGION.sub('', clean(page_text)))
        old = char_counts(baseline[number - 1]) if number <= len(baseline) else collections.Counter()
        got = char_counts(final[number - 1]) if number <= len(final) else collections.Counter()
        got.subtract(old)
        got = collections.Counter({c: n for c, n in got.items() if n})
        if got != want:
            lost, added = sum((want - got).values()), sum((got - want).values())
            raise RebuildError(f'page {number}: text layer differs from transcript ({lost} characters lost, {added} extra)')


def main(argv=None):
    ap = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    ap.add_argument('--input', required=True)
    ap.add_argument('--transcript', required=True)
    ap.add_argument('--output', required=True)
    ap.add_argument('--tsv-dir')
    ap.add_argument('--dpi', type=int, default=300)
    ap.add_argument('--lang', default='eng')
    ap.add_argument('--work-dir', help='scratch space, default beside the output')
    args = ap.parse_args(argv)

    output = Path(args.output).absolute()
    try:
        # Exclusive create: an existing path, which includes the source, can never be overwritten.
        os.close(os.open(output, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o644))
    except FileExistsError:
        print(f'refusing to overwrite existing file: {output}', file=sys.stderr)
        return 2
    try:
        with tempfile.TemporaryDirectory(prefix='.text-layer-', dir=args.work_dir or output.parent) as tmp:
            work = Path(tmp)
            draft = work / 'output.pdf'
            build(args, draft, work)
            os.replace(draft, output)
    except (RebuildError, pikepdf.PdfError, OSError, ValueError) as exc:
        output.unlink(missing_ok=True)
        print(f'error: {exc}', file=sys.stderr)
        return 1
    except BaseException:
        output.unlink(missing_ok=True)
        raise
    print(output)
    return 0


if __name__ == '__main__':
    sys.exit(main())
