"""Builds the full-color product brochure: assets/pdf/custom-air-equipment-brochure.pdf

    python3 tools/make-brochure.py

Needs reportlab and Pillow. Text comes from inc/catalog.php and the admin settings, the same as
tools/make-pdfs.py. Images come from assets/img/brochure/*.jpg (renders from the 3D designer,
rebuilt with: node tools/render-brochure-images.js while the dev server runs). When a site photo
has been saved locally by tools/fetch-images.php, it is used in place of the render.
"""
import json
import math
import subprocess
from pathlib import Path

from reportlab.lib.colors import HexColor, white, Color
from reportlab.lib.pagesizes import letter
from reportlab.lib.units import inch
from reportlab.lib.utils import ImageReader
from reportlab.pdfgen import canvas
from reportlab.platypus import Paragraph
from reportlab.lib.styles import ParagraphStyle

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / "assets" / "pdf" / "custom-air-equipment-brochure.pdf"
IMG = ROOT / "assets" / "img"
DATA = json.loads(subprocess.check_output(["php", str(ROOT / "tools" / "catalog-json.php")]))
S, P, QS, FW = DATA["settings"], DATA["products"], DATA["quick_ship"], DATA["quick_ship_fanwalls"]

FOREST, FOREST2, GREEN, SIGNAL, INK, INK3, LINE, PAPER, MINT = (HexColor(c) for c in (
    "#0E2B1D", "#163D2A", "#22A447", "#B7F04A", "#0C1A12", "#5B6E62", "#D5DCD6", "#F4F6F1", "#E3F1E4"))
W, H = letter
M = 0.6 * inch
SITE = S["site_url"].replace("https://", "")


def st(name, **kw):
    base = dict(fontName="Helvetica", fontSize=10, leading=14.5, textColor=INK)
    base.update(kw)
    return ParagraphStyle(name, **base)


BODY = st("body")
LEDE = st("lede", fontSize=13, leading=18.5)
SMALL = st("small", fontSize=8.6, leading=12, textColor=INK3)
WBODY = st("wbody", textColor=white)
WLEDE = st("wlede", fontSize=13, leading=18.5, textColor=HexColor("#D9E7DC"))


def image(key, render):
    """A site photo saved locally wins over the 3D render."""
    for ext in ("jpg", "webp", "png"):
        f = IMG / f"{key}.{ext}"
        if key and f.is_file() and ext != "webp":
            return str(f)
    return str(IMG / "brochure" / f"{render}.jpg")


def para(c, text, style, x, y, w):
    """Draws a paragraph with its top at y; returns the y below it."""
    p = Paragraph(text, style)
    _, h = p.wrap(w, 1000)
    p.drawOn(c, x, y - h)
    return y - h


def pic(c, path, x, y, w, h, radius=10):
    """Cover-fits an image into a rounded box."""
    im = ImageReader(path)
    iw, ih = im.getSize()
    s = max(w / iw, h / ih)
    dw, dh = iw * s, ih * s
    c.saveState()
    p = c.beginPath(); p.roundRect(x, y, w, h, radius); c.clipPath(p, stroke=0, fill=0)
    c.drawImage(im, x + (w - dw) / 2, y + (h - dh) / 2, dw, dh)
    c.restoreState()


def mark(c, x, y, s):
    c.setFillColor(FOREST2); c.roundRect(x, y, s, s, s * 0.15, fill=1, stroke=0)
    cx, cy, r = x + s / 2, y + s / 2, s * 0.31
    c.setStrokeColor(SIGNAL); c.setLineWidth(s * 0.05); c.circle(cx, cy, r, fill=0, stroke=1)
    c.setFillColor(GREEN)
    for k in range(5):
        a = math.radians(k * 72)
        p = c.beginPath(); p.moveTo(cx, cy)
        p.lineTo(cx + r * 0.95 * math.cos(a), cy + r * 0.95 * math.sin(a))
        p.lineTo(cx + r * 0.95 * math.cos(a + 0.6), cy + r * 0.95 * math.sin(a + 0.6))
        p.close(); c.drawPath(p, fill=1, stroke=0)
    c.setFillColor(SIGNAL); c.circle(cx, cy, s * 0.07, fill=1, stroke=0)


def brand(c, x, y, dark=True):
    mark(c, x, y - 0.42 * inch, 0.48 * inch)
    c.setFillColor(white if dark else FOREST); c.setFont("Helvetica-Bold", 12.5)
    c.drawString(x + 0.6 * inch, y - 0.17 * inch, S["company_name"].upper())
    c.setFillColor(SIGNAL if dark else GREEN); c.setFont("Helvetica-Bold", 7.5)
    c.drawString(x + 0.6 * inch, y - 0.33 * inch, S["parent_line"].upper())


def kicker(c, x, y, num, text, dark=False):
    c.setFont("Courier-Bold", 8.5)
    c.setFillColor(SIGNAL if dark else GREEN); c.drawString(x, y, num)
    c.setFillColor(HexColor("#BFD3C4") if dark else INK3)
    c.drawString(x + 22 if num else x, y, ("/  " if num else "") + text.upper())


def title(c, text, x, y, w, size=30, color=INK):
    return para(c, text, st("t", fontName="Helvetica-Bold", fontSize=size, leading=size * 1.08, textColor=color), x, y, w)


def page_frame(c, n, section):
    c.setFillColor(PAPER); c.rect(0, 0, W, H, fill=1, stroke=0)
    c.setFillColor(GREEN); c.rect(0, H - 6, W, 6, fill=1, stroke=0)
    c.setFillColor(INK3); c.setFont("Helvetica", 7.8)
    c.drawString(M, 0.42 * inch, f"{S['company_name']}, {S['parent_line']}  ·  {section}")
    c.drawRightString(W - M, 0.42 * inch, f"{S['phone']}  ·  {SITE}  ·  {n:02d}")


def specs(c, rows, x, y, w, dark=False):
    for k, v in rows:
        c.setStrokeColor(HexColor("#2E5A43") if dark else LINE); c.setLineWidth(0.6); c.line(x, y, x + w, y)
        c.setFont("Courier-Bold", 7.6); c.setFillColor(SIGNAL if dark else GREEN)
        c.drawString(x, y - 14, k.upper())
        yy = para(c, v, st("sv", fontSize=9.6, leading=12.5, textColor=white if dark else INK), x + w * 0.42, y - 5, w * 0.58)
        y = min(y - 24, yy - 7)
    return y


def bullets(c, items, x, y, w, style=BODY, dot=GREEN, gap=5):
    for t in items:
        c.setFillColor(dot); c.circle(x + 3, y - 6.5, 2.6, fill=1, stroke=0)
        y = para(c, t, style, x + 14, y, w - 14) - gap
    return y


def stat(c, x, y, w, big, small, dark=False):
    c.setFillColor(SIGNAL if dark else GREEN); c.rect(x, y, 26, 3, fill=1, stroke=0)
    para(c, big, st("sb", fontName="Helvetica-Bold", fontSize=19, leading=21, textColor=white if dark else FOREST), x, y - 8, w)
    para(c, small, st("ss", fontSize=8.6, leading=11.5, textColor=HexColor("#BFD3C4") if dark else INK3), x, y - 34, w)


def chip(c, x, y, text, bg=SIGNAL, fg=FOREST):
    c.setFont("Courier-Bold", 7.6)
    w = c.stringWidth(text.upper(), "Courier-Bold", 7.6) + 14
    c.setFillColor(bg); c.roundRect(x, y, w, 15, 7.5, fill=1, stroke=0)
    c.setFillColor(fg); c.drawString(x + 7, y + 4.6, text.upper())
    return w


# ---------------------------------------------------------------- pages

def cover(c):
    c.setFillColor(FOREST); c.rect(0, 0, W, H, fill=1, stroke=0)
    # soft rings, echoing the fan mark
    c.setStrokeColor(Color(0.72, 0.94, 0.29, alpha=0.08)); c.setLineWidth(1.2)
    for r in range(60, 560, 46):
        c.circle(W + 40, H - 120, r, fill=0, stroke=1)
    brand(c, M, H - M)
    c.setFillColor(white); c.setFont("Courier-Bold", 8.5)
    c.drawRightString(W - M, H - M - 0.2 * inch, "PRODUCT BROCHURE")
    y = H - 2.0 * inch
    chip(c, M, y, "Built to order  ·  Quick ship  ·  Retrofit")
    y = title(c, "Air handlers and fans,<br/>built to your drawing.", M, y - 20, W - 2 * M, 40, white)
    para(c, "Custom and double-deck air handling units, fan arrays, industrial fans and knockdown "
         "retrofits, designed with your engineer and tested in our factory before they ship.",
         WLEDE, M, y - 14, 5.4 * inch)
    pic(c, image("factory-ahu", "hospital"), M, 1.35 * inch, W - 2 * M, 5.0 * inch, 14)
    c.setFillColor(SIGNAL); c.roundRect(M + 16, 1.35 * inch + 16, 2.35 * inch, 0.62 * inch, 8, fill=1, stroke=0)
    c.setFillColor(FOREST); c.setFont("Courier-Bold", 7.4); c.drawString(M + 28, 1.35 * inch + 50, "SHOWN")
    c.setFont("Helvetica-Bold", 10); c.drawString(M + 28, 1.35 * inch + 33, "Hospital unit, 30,000 CFM")
    c.setFillColor(white); c.setFont("Helvetica-Bold", 12); c.drawString(M, 0.75 * inch, S["phone"])
    c.setFillColor(SIGNAL); c.drawRightString(W - M, 0.75 * inch, SITE)
    c.showPage()


def about(c):
    page_frame(c, 2, "Who we are")
    y = H - 0.95 * inch
    kicker(c, M, y, "01", "Who we are")
    y = title(c, "One builder from the first sketch to start-up.", M, y - 14, 4.6 * inch, 28)
    y = para(c, f"{S['company_name']}, {S['parent_line'].replace('An ', 'an ')}, builds "
             "air handling equipment the way engineers draw it: any arrangement, any size limit, any access route into the building. "
             "Every unit is designed around your schedule, built in our plant and run on our test floor "
             "before it ships.", LEDE, M, y - 12, 4.6 * inch)
    pic(c, image("engineers", "hospital-closed"), M + 4.85 * inch, H - 4.05 * inch, W - 2 * M - 4.85 * inch, 3.15 * inch)
    # stats band
    y = H - 4.75 * inch
    c.setFillColor(FOREST); c.roundRect(M, y - 1.25 * inch, W - 2 * M, 1.35 * inch, 12, fill=1, stroke=0)
    cw = (W - 2 * M - 0.5 * inch) / 4
    for i, (b, s) in enumerate([("150,000", "CFM in one custom air handler"), ("2 to 36", "fans per array, with N+1 standard"),
                                ("1%", "casing leakage or less at design airflow"), ("30 in. w.g.", "industrial fan pressure, to 800 °F")]):
        stat(c, M + 0.25 * inch + i * cw, y - 0.15 * inch, cw - 14, b, s, dark=True)
    # why
    y = H - 6.4 * inch
    kicker(c, M, y, "", "Why engineers choose us")
    cols = [("Designed with you", "Our engineers work from your schedule and drawings, and send submittals with "
             "performance data, drawings and wiring diagrams."),
            ("Built to fit", "Single or double deck, split into sections for rigging, or knocked down to fit through "
             "a 36 in. door and rebuilt in place."),
            ("Tested before it ships", "Casing leakage, deflection, airflow, sound and run tests on our factory "
             "floor, with witness testing on request."),
            ("Supported after", "Start-up, training, spare parts and service from the people who built it.")]
    cw = (W - 2 * M - 0.3 * inch) / 2
    for i, (h, t) in enumerate(cols):
        x = M + (i % 2) * (cw + 0.3 * inch)
        yy = y - 22 - (i // 2) * 1.05 * inch
        c.setFillColor(MINT); c.roundRect(x, yy - 0.9 * inch, cw, 0.92 * inch, 9, fill=1, stroke=0)
        c.setFillColor(GREEN); c.roundRect(x, yy - 0.9 * inch, 5, 0.92 * inch, 2, fill=1, stroke=0)
        c.setFillColor(FOREST); c.setFont("Helvetica-Bold", 11); c.drawString(x + 18, yy - 18, h)
        para(c, t, st("w", fontSize=9.2, leading=12.8), x + 18, yy - 26, cw - 30)
    c.showPage()


def product_page(c, n, num, slug, render, photo, features, extra=None):
    p = P[slug]
    page_frame(c, n, p["name"])
    y = H - 0.95 * inch
    kicker(c, M, y, num, p["code"])
    y = title(c, p["name"].capitalize() + ".", M, y - 14, W - 2 * M, 30)
    y = para(c, p["lede"], LEDE, M, y - 10, 5.8 * inch)
    ih = 3.55 * inch
    pic(c, image(photo, render), M, y - 16 - ih, W - 2 * M, ih)
    y = y - 16 - ih - 0.3 * inch
    colw = (W - 2 * M - 0.4 * inch) / 2
    kicker(c, M, y, "", "What you can specify")
    bullets(c, features, M, y - 14, colw)
    kicker(c, M + colw + 0.4 * inch, y, "", "Key specifications")
    specs(c, list(p["specs"].items()), M + colw + 0.4 * inch, y - 10, colw)
    if extra:
        extra(c)
    c.showPage()


def fan_art(c, x, y, w, h):
    """A centrifugal fan drawn in brand colors, for the industrial fan panel."""
    c.saveState()
    p = c.beginPath(); p.roundRect(x, y, w, h, 10); c.clipPath(p, stroke=0, fill=0)
    c.setFillColor(MINT); c.rect(x, y, w, h, fill=1, stroke=0)
    cx, cy, r = x + w * 0.44, y + h * 0.5, min(w, h) * 0.36
    # scroll housing
    c.setFillColor(FOREST)
    pth = c.beginPath(); pth.moveTo(cx + r * 1.18, cy + r * 1.18)
    for k in range(0, 300, 6):
        a = math.radians(90 - k); rr = r * (1.0 + 0.18 * k / 300)
        pth.lineTo(cx + rr * math.cos(a), cy + rr * math.sin(a))
    pth.lineTo(cx + r * 1.18, cy + r * 1.18 - 0.0); pth.close(); c.drawPath(pth, fill=1, stroke=0)
    c.rect(cx, cy + r * 1.0, r * 1.18 + w, r * 0.18 + 1, fill=1, stroke=0)
    c.setFillColor(FOREST2); c.rect(cx + r * 1.0, cy + r * 0.62, w, r * 0.56, fill=1, stroke=0)
    # wheel
    c.setFillColor(HexColor("#D9E2DB")); c.circle(cx, cy, r * 0.92, fill=1, stroke=0)
    c.setStrokeColor(GREEN); c.setLineWidth(3)
    for k in range(14):
        a = math.radians(k * 360 / 14)
        p2 = c.beginPath(); p2.moveTo(cx + r * 0.42 * math.cos(a), cy + r * 0.42 * math.sin(a))
        p2.curveTo(cx + r * 0.7 * math.cos(a + 0.15), cy + r * 0.7 * math.sin(a + 0.15),
                   cx + r * 0.85 * math.cos(a + 0.3), cy + r * 0.85 * math.sin(a + 0.3),
                   cx + r * 0.9 * math.cos(a + 0.42), cy + r * 0.9 * math.sin(a + 0.42))
        c.drawPath(p2, fill=0, stroke=1)
    c.setFillColor(FOREST); c.circle(cx, cy, r * 0.36, fill=1, stroke=0)
    c.setFillColor(SIGNAL); c.circle(cx, cy, r * 0.12, fill=1, stroke=0)
    # base and motor
    c.setFillColor(INK3); c.rect(x + w * 0.08, y + h * 0.06, w * 0.84, h * 0.05, fill=1, stroke=0)
    c.setFillColor(GREEN); c.roundRect(cx - r * 0.5, y + h * 0.11, r, cy - r * 1.05 - y - h * 0.11 + 2, 3, fill=1, stroke=0)
    # airflow arrow
    c.setFillColor(SIGNAL)
    ay = cy + r * 0.9
    a = c.beginPath(); a.moveTo(x + w - 34, ay + 9); a.lineTo(x + w - 14, ay); a.lineTo(x + w - 34, ay - 9); a.close()
    c.drawPath(a, fill=1, stroke=0)
    c.restoreState()


def two_products(c, n, num, title_text, left, right):
    page_frame(c, n, title_text)
    y = H - 0.95 * inch
    kicker(c, M, y, num, title_text)
    colw = (W - 2 * M - 0.35 * inch) / 2
    for i, (slug_or_none, head, lede, render, photo, rows, feats, tag) in enumerate((left, right)):
        x = M + i * (colw + 0.35 * inch)
        yy = y - 18
        if tag:
            chip(c, x, yy - 15, tag); yy -= 24
        yy = title(c, head, x, yy, colw, 21)
        yy = para(c, lede, st("l2", fontSize=10.5, leading=15), x, yy - 8, colw)
        ih = 3.1 * inch
        if render == "fan-art" and not any((IMG / f"{photo}.{e}").is_file() for e in ("jpg", "png")):
            fan_art(c, x, yy - 12 - ih, colw, ih)
        else:
            pic(c, image(photo, render), x, yy - 12 - ih, colw, ih)
        yy -= 12 + ih + 18
        yy = bullets(c, feats, x, yy, colw, st("b2", fontSize=9.4, leading=13))
        specs(c, rows, x, yy - 8, colw)
    c.showPage()


def quick_ship(c):
    page_frame(c, 6, "Quick-ship models")
    c.setFillColor(FOREST); c.rect(0, H - 3.5 * inch, W, 3.5 * inch - 6, fill=1, stroke=0)
    y = H - 0.95 * inch
    kicker(c, M, y, "05", "Quick ship", dark=True)
    y = title(c, "Standard models, ready when you are.", M, y - 14, 4.3 * inch, 28, white)
    para(c, "Built from stocked sections and proven layouts, so they ship faster than a fully custom unit. "
         "Need a change? Any quick-ship model can be modified in the 3D designer and quoted as custom.",
         WLEDE, M, y - 10, 4.3 * inch)
    pic(c, image("", "qs-indoor"), M + 4.6 * inch, H - 3.25 * inch, W - 2 * M - 4.6 * inch, 2.45 * inch)
    y = H - 3.85 * inch
    for line in QS.values():
        c.setFillColor(white); c.roundRect(M, y - 1.12 * inch, W - 2 * M, 1.12 * inch, 10, fill=1, stroke=0)
        c.setStrokeColor(LINE); c.roundRect(M, y - 1.12 * inch, W - 2 * M, 1.12 * inch, 10, fill=0, stroke=1)
        chip(c, M + 14, y - 26, line["prefix"])
        c.setFillColor(FOREST); c.setFont("Helvetica-Bold", 12.5); c.drawString(M + 76, y - 22, line["name"])
        para(c, line["desc"], st("qd", fontSize=8.8, leading=12, textColor=INK3), M + 14, y - 34, 3.6 * inch)
        sizes = line["sizes"]
        c.setFont("Courier-Bold", 7.4); c.setFillColor(GREEN)
        c.drawString(M + 4.0 * inch, y - 20, f"MODELS  ·  {line['esp']} IN. W.G. EXTERNAL STATIC")
        x0, yy = M + 4.0 * inch, y - 36
        for s in sizes:
            code = f"{line['prefix']}-{s // 1000:02d}"
            w = c.stringWidth(code, "Helvetica-Bold", 8) + 12
            if x0 + w > W - M - 12:
                x0, yy = M + 4.0 * inch, yy - 30
            c.setFillColor(MINT); c.roundRect(x0, yy - 22, w, 24, 5, fill=1, stroke=0)
            c.setFillColor(FOREST); c.setFont("Helvetica-Bold", 8); c.drawString(x0 + 6, yy - 9, code)
            c.setFillColor(INK3); c.setFont("Helvetica", 6.8); c.drawString(x0 + 6, yy - 18, f"{s:,} CFM")
            x0 += w + 5
        y -= 1.25 * inch
    # fan walls table
    y -= 0.1 * inch
    kicker(c, M, y, "", "Quick-ship fan walls")
    y -= 14
    heads = ["Model", "Grid", "Fans", "Airflow", "Wall size"]
    xs = [M, M + 1.3 * inch, M + 2.3 * inch, M + 3.1 * inch, M + 4.9 * inch]
    c.setFillColor(FOREST); c.roundRect(M, y - 20, W - 2 * M, 20, 5, fill=1, stroke=0)
    c.setFillColor(SIGNAL); c.setFont("Courier-Bold", 7.6)
    for x, h_ in zip(xs, heads):
        c.drawString(x + 10, y - 13, h_.upper())
    y -= 20
    for i, row in enumerate(FW):
        if i % 2 == 0:
            c.setFillColor(white); c.rect(M, y - 19, W - 2 * M, 19, fill=1, stroke=0)
        c.setFillColor(INK)
        for j, (x, v) in enumerate(zip(xs, row)):
            c.setFont("Helvetica-Bold" if j == 0 else "Helvetica", 9); c.drawString(x + 10, y - 13, v)
        y -= 19
    c.showPage()


def markets(c):
    page_frame(c, 7, "Markets and testing")
    y = H - 0.95 * inch
    kicker(c, M, y, "06", "Markets we serve")
    y = title(c, "Built for buildings that can't stop breathing.", M, y - 14, 5.6 * inch, 26)
    y -= 0.2 * inch
    cw = (W - 2 * M - 3 * 0.18 * inch) / 4
    chh = 2.15 * inch
    tones = [FOREST, GREEN, FOREST2, HexColor("#2F7D4A")]
    for i, (name, _ph, short, build) in enumerate(DATA["markets"].values()):
        x = M + (i % 4) * (cw + 0.18 * inch)
        yy = y - (i // 4) * (chh + 0.18 * inch)
        c.setFillColor(white); c.roundRect(x, yy - chh, cw, chh, 9, fill=1, stroke=0)
        c.setFillColor(tones[(i + i // 4) % 4]); c.roundRect(x, yy - 0.5 * inch, cw, 0.5 * inch, 9, fill=1, stroke=0)
        c.rect(x, yy - 0.5 * inch, cw, 0.2 * inch, fill=1, stroke=0)
        c.setFillColor(SIGNAL); c.setFont("Courier-Bold", 7); c.drawString(x + 10, yy - 15, f"{i + 1:02d}")
        c.setFillColor(white); c.setFont("Helvetica-Bold", 10); c.drawString(x + 10, yy - 30, name)
        yb = para(c, short, st("ms", fontSize=7.9, leading=10.6, textColor=INK3), x + 10, yy - 0.6 * inch, cw - 20)
        bullets(c, build[:2], x + 8, yb - 6, cw - 16, st("mb", fontSize=7.6, leading=10), gap=3)
    y -= 2 * chh + 0.18 * inch + 0.4 * inch
    # testing band
    bh = y - 0.8 * inch
    c.setFillColor(FOREST); c.roundRect(M, 0.8 * inch, W - 2 * M, bh, 12, fill=1, stroke=0)
    iw = 2.9 * inch
    pic(c, image("factory-testing", "clean"), W - M - iw - 14, 0.8 * inch + 14, iw, bh - 28, 8)
    kicker(c, M + 20, y - 26, "", "Factory testing", dark=True)
    yy = title(c, "Proven on our floor, not yours.", M + 20, y - 40, 3.6 * inch, 19, white)
    bullets(c, ["Casing leakage and panel deflection tests on every unit",
                "Fan run tests with vibration readings and airflow traverse",
                "Coil pressure tests and controls checkout before shipping",
                "Sound testing and witnessed tests on request"],
            M + 20, yy - 10, 3.7 * inch, st("tb", fontSize=9.4, leading=13, textColor=white), dot=SIGNAL)
    c.showPage()


def back(c):
    c.setFillColor(FOREST); c.rect(0, 0, W, H, fill=1, stroke=0)
    c.setStrokeColor(Color(0.72, 0.94, 0.29, alpha=0.07)); c.setLineWidth(1.2)
    for r in range(60, 520, 46):
        c.circle(-60, 120, r, fill=0, stroke=1)
    y = H - 0.95 * inch
    kicker(c, M, y, "07", "Design it in 3D", dark=True)
    y = title(c, "Build your unit online, then send it to us for a quote.", M, y - 14, W - 2 * M, 28, white)
    pic(c, image("", "lab"), M, y - 18 - 3.3 * inch, W - 2 * M, 3.3 * inch, 12)
    y -= 18 + 3.3 * inch + 0.35 * inch
    steps = [("Pick a starting point", "A quick-ship model or a typical unit for hospitals, labs, data halls and more."),
             ("Change anything", "Step through 13 screens of options, or open them all at once. The model updates as you go."),
             ("Send it for a quote", "Your design goes straight into the quote form, and an engineer follows up.")]
    cw = (W - 2 * M - 0.5 * inch) / 3
    for i, (h_, t) in enumerate(steps):
        x = M + i * (cw + 0.25 * inch)
        c.setFillColor(SIGNAL); c.circle(x + 13, y - 13, 13, fill=1, stroke=0)
        c.setFillColor(FOREST); c.setFont("Helvetica-Bold", 12); c.drawCentredString(x + 13, y - 17.5, str(i + 1))
        c.setFillColor(white); c.setFont("Helvetica-Bold", 11.5); c.drawString(x, y - 46, h_)
        para(c, t, st("bs", fontSize=9.2, leading=13, textColor=HexColor("#BFD3C4")), x, y - 54, cw)
    # contact card
    ch = 1.85 * inch
    c.setFillColor(white); c.roundRect(M, 0.7 * inch, W - 2 * M, ch, 12, fill=1, stroke=0)
    brand(c, M + 22, 0.7 * inch + ch - 20, dark=False)
    c.setFillColor(INK3); c.setFont("Helvetica", 9.2)
    c.drawString(M + 22, 0.7 * inch + 0.72 * inch, S["tagline"])
    c.drawString(M + 22, 0.7 * inch + 0.5 * inch, "Phones answered 24 hours a day, 7 days a week.")
    if S.get("address"):
        c.drawString(M + 22, 0.7 * inch + 0.28 * inch, S["address"])
    x = M + 4.15 * inch
    for i, (k, v) in enumerate([("CALL", S["phone"]), ("EMAIL", S["email"]), ("DESIGN AND QUOTE", SITE + "/design")]):
        yy = 0.7 * inch + ch - 26 - i * 0.48 * inch
        c.setFillColor(GREEN); c.setFont("Courier-Bold", 7.6); c.drawString(x, yy, k)
        c.setFillColor(FOREST); c.setFont("Helvetica-Bold", 12.5); c.drawString(x, yy - 15, v)
    c.setFillColor(HexColor("#8FB09A")); c.setFont("Helvetica", 7.2)
    c.drawCentredString(W / 2, 0.38 * inch, "Specifications are subject to change without notice. Images are renders from our 3D unit designer.")
    c.showPage()


def main():
    c = canvas.Canvas(str(OUT), pagesize=letter)
    c.setTitle(f"{S['company_name']} product brochure")
    c.setAuthor(f"{S['company_name']}, {S['parent_line']}")
    c.setSubject("Custom air handling units, fan arrays, industrial fans, retrofit units and quick-ship models")
    cover(c)
    about(c)
    product_page(c, 3, "02", "custom-air-handlers", "hospital", "factory-ahu", [
        "Indoor, outdoor, penthouse, stacked or double-deck arrangements",
        "Draw-through or blow-through, left or right hand",
        "Hot water, chilled water, steam, DX and electric coils, with preheat and reheat",
        "Enthalpy wheels, plate exchangers, heat pipes and run-around loops",
        "MERV 8 to HEPA filtration, UV-C, humidifiers and sound attenuators",
        "Split into sections for rigging, or shipped in one piece",
    ])
    two_products(c, 4, "03", "Fans", (
        "fan-arrays", "Fan arrays.", P["fan-arrays"]["lede"], "data-hall", "fan-array",
        list(P["fan-arrays"]["specs"].items())[:4],
        ["Built into new units or retrofitted into old built-up systems", "Flat pressure curves and lower sound than one large fan"], "Series FA"), (
        "industrial-fans", "Industrial fans.", P["industrial-fans"]["lede"], "fan-art", "industrial-fan",
        list(P["industrial-fans"]["specs"].items())[:4],
        ["Steel, stainless and coated construction", "Arrangements 1, 3, 4, 8 and 9, with high-temperature bearings"], "Series IF"))
    two_products(c, 5, "04", "Double-deck, outdoor and retrofit", (
        None, "Double-deck and outdoor units.", "Supply and exhaust stacked around energy recovery, "
        "in weatherproof casings with thermally broken walls and roof slope for drainage.", "qs-double", "rooftop-lift",
        [("Decks", "Single or double, with a shared wheel"), ("Casing", "2 in. or 4 in., thermally broken"), ("Roof", "Sloped, standing seam")],
        ["Fits where two side-by-side units won't", "Curb or rail mounted, with a service vestibule option"], "Series AH"), (
        "retrofit-knockdown", "Retrofit and knockdown.", P["retrofit-knockdown"]["lede"], "qs-outdoor", "knockdown",
        list(P["retrofit-knockdown"]["specs"].items())[:4],
        ["Matched to existing curbs, ducts and piping", "Installed over weekends or school breaks"], "Series KD"))
    quick_ship(c)
    markets(c)
    back(c)
    c.save()
    print(f"Wrote {OUT.relative_to(ROOT)} ({OUT.stat().st_size // 1024} KB)")


if __name__ == "__main__":
    main()
