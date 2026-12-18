#!/usr/bin/env python3
# AGPL-3.0-or-later - The Archive and Heritage Digital Commons Group (Pty) Ltd
"""Offline check for rebuild_text_layer.py. Generates its own sample PDF in a temp folder.

    <python with ocrmypdf> ahgPreservationPlugin/testing/test_rebuild_text_layer.py
"""
import hashlib
import io
import subprocess
import sys
import tempfile
from pathlib import Path

import ocrmypdf
import pikepdf
from ocrmypdf.font import MultiFontManager
from ocrmypdf.fpdf_renderer import Fpdf2PdfRenderer
from ocrmypdf.hocrtransform.hocr_parser import HocrParser
from PIL import Image, ImageDraw, ImageFont

sys.dont_write_bytecode = True
sys.path.insert(0, str(Path(__file__).resolve().parents[1] / 'lib' / 'python'))
import rebuild_text_layer as rtl  # noqa: E402

SCRIPT = Path(rtl.__file__)
DPI = 150
W, H = 1240, 1754
OLD = 'STALEOLDLAYER'
FONT = ImageFont.truetype(str(Path(ocrmypdf.__file__).parent / 'data' / 'NotoSans-Regular.ttf'), 34)


def page_image(lines, rotate=0):
    image = Image.new('L', (W, H), 255)
    draw = ImageDraw.Draw(image)
    for y, text in lines:
        draw.text((120, y), text, fill=0, font=FONT)
    return image.rotate(rotate, expand=True) if rotate else image


def sample_pdf(path):
    """Four image pages, each carrying a stale invisible text layer. Page 3 has /Rotate 90."""
    images = [
        page_image([(200, 'The harbour commission met on Tuesday'), (300, 'to consider the new breakwater tender')]),
        page_image([(200, 'Annual report of the museum board')]),
        page_image([(200, 'Letter from the Cape Town office')], rotate=90),
        page_image([]),
    ]
    pdf = pikepdf.new()
    for n, image in enumerate(images):
        buffer = io.BytesIO()
        image.save(buffer, 'PDF', resolution=DPI)
        buffer.seek(0)
        with pikepdf.open(buffer) as one:
            pdf.pages.extend(one.pages)
        page = pdf.pages[n]
        page.obj.Resources.Font = pikepdf.Dictionary(
            F1=pdf.make_indirect(pikepdf.Dictionary(Type=pikepdf.Name.Font, Subtype=pikepdf.Name.Type1,
                                                    BaseFont=pikepdf.Name.Helvetica)))
        page.contents_add(f'BT 3 Tr /F1 12 Tf 72 700 Td ({OLD}) Tj ET'.encode(), prepend=False)
    pdf.pages[2].obj.Rotate = 90
    pdf.save(path)


TRANSCRIPT = '\f'.join([
    # Anchored, with one word corrected and one whole line Tesseract cannot see.
    'The harbour commission met on Tuesday\nto consider the new breakwater tender\n'
    'a closing line that was never printed',
    # Two regions: a tall thin spine with no anchors (the renderer trap), and an anchored body.
    '--- region at 20 40 60 1600\nZULU SPINE\nVOL IX\n--- region at 100 150 1100 150\n'
    'Annual report of the museum board',
    'Letter from the Cape Town office',
    '',
])


def text_of(pdf, page):
    return subprocess.run(['pdftotext', '-f', str(page), '-l', str(page), str(pdf), '-'],
                          capture_output=True, text=True, check=True).stdout


def word_box(pdf, page, word):
    out = subprocess.run(['pdftotext', '-bbox', '-f', str(page), '-l', str(page), str(pdf), '-'],
                         capture_output=True, text=True, check=True).stdout
    for line in out.splitlines():
        if f'>{word}</word>' in line:
            return [float(line.split(f'{k}="')[1].split('"')[0]) for k in ('xMin', 'yMin', 'xMax', 'yMax')]
    raise AssertionError(f'{word} not found on page {page}')


def renders(tmp, name, bbox, words):
    """Text the real renderer keeps for one hand-built line with this box."""
    left, top, right, bottom = bbox
    spans = ''.join(f"<span class='ocrx_word' id='w{i}' title='bbox {left} {top} {right} {bottom}'>{w}</span> "
                    for i, w in enumerate(words))
    hocr = ('<?xml version="1.0" encoding="UTF-8"?><html xmlns="http://www.w3.org/1999/xhtml"><body>'
            f"<div class='ocr_page' id='p' title='bbox 0 0 {W} {H}; ppageno 0; scan_res {DPI} {DPI}'>"
            f"<p class='ocr_par' id='a'><span class='ocr_line' id='l' title='bbox {left} {top} {right} {bottom}; "
            f"baseline 0 0'>{spans}</span></p></div></body></html>")
    source, target = tmp / f'{name}.hocr', tmp / f'{name}.pdf'
    source.write_text(hocr, encoding='utf-8')
    fonts = MultiFontManager(Path(ocrmypdf.__file__).parent / 'data')
    Fpdf2PdfRenderer(page=HocrParser(source).parse(), dpi=DPI, multi_font_manager=fonts,
                     invisible_text=True).render(target)
    return text_of(target, 1)


def main():
    with tempfile.TemporaryDirectory() as folder:
        tmp = Path(folder)
        source, transcript, output = tmp / 'in.pdf', tmp / 't.txt', tmp / 'out.pdf'
        sample_pdf(source)
        transcript.write_text(TRANSCRIPT, encoding='utf-8')
        assert OLD in text_of(source, 1), 'sample should start with a stale layer'
        before = hashlib.sha256(source.read_bytes()).hexdigest()

        # The trap is real in this renderer version, and the guard avoids it.
        tall = (20, 40, 80, 1640)
        assert 'SPINE' not in renders(tmp, 'tall', tall, ['ZULU', 'SPINE']), 'renderer no longer drops tall lines'
        fitted = rtl.fit_line([('ZULU', (20, 40, 50, 1640), 0), ('SPINE', (50, 40, 80, 1640), 0)], W, H)
        box = (20, fitted[0][1][1], 80, fitted[0][1][3])
        assert 'SPINE' in renders(tmp, 'fitted', box, ['ZULU', 'SPINE']), 'fit_line did not keep the line'

        done = subprocess.run([sys.executable, str(SCRIPT), '--input', str(source), '--transcript', str(transcript),
                               '--output', str(output), '--dpi', str(DPI)], capture_output=True, text=True)
        assert done.returncode == 0, done.stderr

        pages = [text_of(output, n) for n in range(1, 5)]
        assert not any(OLD in p for p in pages), 'old text layer survived'
        for n, page in enumerate(TRANSCRIPT.split('\f')):
            want = rtl.char_counts(rtl.REGION.sub('', page))
            assert rtl.char_counts(pages[n]) == want, f'page {n + 1}: text differs, a line was dropped or added'
        assert 'closing line' in ' '.join(pages[0].split()), 'unseen line missing'
        assert 'ZULU' in pages[1] and 'SPINE' in pages[1], 'spine line dropped'

        # A search lands in the right region: 150 dpi pixels to points.
        x_min, _, x_max, _ = word_box(output, 2, 'ZULU')
        assert 20 * 72 / DPI - 1 <= x_min and x_max <= 80 * 72 / DPI + 1, 'spine word outside its region'
        x_min, y_min, _, y_max = word_box(output, 2, 'museum')
        assert x_min >= 100 * 72 / DPI and 150 * 72 / DPI <= y_min and y_max <= 300 * 72 / DPI, 'body word misplaced'
        # Rotated page: the word must sit where the rotated image shows it.
        rendered = subprocess.run(['pdftotext', '-bbox', '-f', '3', '-l', '3', str(output), '-'],
                                  capture_output=True, text=True, check=True).stdout
        assert 'Letter' in rendered, 'rotated page lost its text'
        x_min, y_min, _, _ = word_box(output, 3, 'Letter')
        assert abs(x_min - 120 * 72 / DPI) < 15 and abs(y_min - 205 * 72 / DPI) < 15, f'rotated text misplaced at {x_min},{y_min}'

        claim = rtl.file_claims_pdfa(output)
        assert claim['pass'] and claim['conformance'].lower() == 'pdf/a-2b', claim
        with pikepdf.open(output) as pdf:
            assert not pdf.is_linearized, 'output is linearised'
        info = subprocess.run(['pdfinfo', str(output)], capture_output=True, text=True, check=True)
        assert 'linearization' not in info.stderr.lower(), info.stderr

        assert hashlib.sha256(source.read_bytes()).hexdigest() == before, 'source PDF changed'
        refused = subprocess.run([sys.executable, str(SCRIPT), '--input', str(source), '--transcript', str(transcript),
                                  '--output', str(source)], capture_output=True, text=True)
        assert refused.returncode == 2, refused.stderr
        assert hashlib.sha256(source.read_bytes()).hexdigest() == before, 'source PDF overwritten'

        bad = tmp / 'short.txt'
        bad.write_text('one page only', encoding='utf-8')
        failed = tmp / 'failed.pdf'
        result = subprocess.run([sys.executable, str(SCRIPT), '--input', str(source), '--transcript', str(bad),
                                 '--output', str(failed)], capture_output=True, text=True)
        assert result.returncode == 1 and not failed.exists(), 'a failed run left an output file'

        # Second pass on our own PDF/A: its layer sits in overlay forms, and must be replaced too.
        second_text = tmp / 'second.txt'
        second_text.write_text('Replacement wording alpha\fReplacement wording beta\fgamma\f', encoding='utf-8')
        second = tmp / 'second.pdf'
        again = subprocess.run([sys.executable, str(SCRIPT), '--input', str(output), '--transcript', str(second_text),
                                '--output', str(second), '--dpi', str(DPI)], capture_output=True, text=True)
        assert again.returncode == 0, again.stderr
        assert 'harbour' not in text_of(second, 1) and 'alpha' in text_of(second, 1), 'overlay layer not replaced'

        # Visible text sharing a block with hidden text must stop the run, not shift the visible text.
        mixed, mixed_out = tmp / 'mixed.pdf', tmp / 'mixed-out.pdf'
        with pikepdf.open(source) as pdf:
            pdf.pages[0].contents_add(b'BT /F1 12 Tf 3 Tr 72 600 Td (hidden) Tj 0 Tr (shown) Tj ET', prepend=False)
            pdf.save(mixed)
        try:
            rtl.strip_text_layer(mixed, mixed_out)
            raise AssertionError('mixed block was not refused')
        except rtl.RebuildError:
            pass
    print('OK: text replaced, no lines dropped, PDF/A-2B claimed, not linearised, source untouched')


if __name__ == '__main__':
    main()
