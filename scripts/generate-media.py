#!/usr/bin/env python3
"""Optional: recreate original diagram images and silent video (Pillow + FFmpeg)."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont
import math
import subprocess

ROOT = Path(__file__).resolve().parents[1]
ASSETS = ROOT / "assets"
ASSETS.mkdir(exist_ok=True)
FONT = "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf"
BOLD = "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf"
GREEN = "#2c5846"
CREAM = "#fbfaf0"


def font(size, bold=False):
    return ImageFont.truetype(BOLD if bold else FONT, size)


def rounded(draw, box, fill, radius=14, outline=None, width=1):
    draw.rounded_rectangle(box, radius=radius, fill=fill, outline=outline, width=width)


def star(draw, x, y, radius, color, width=4):
    for angle in range(0, 180, 45):
        a = math.radians(angle)
        dx, dy = radius * math.cos(a), radius * math.sin(a)
        draw.line((x - dx, y - dy, x + dx, y + dy), fill=color, width=width)


# A miniature original website mock-up, not a screenshot of another product.
im = Image.new("RGB", (1100, 700), "#cdd9bf")
d = ImageDraw.Draw(im)
d.ellipse((820, -160, 1240, 260), fill="#bdceac")
rounded(d, (142, 96, 978, 624), "#b4c4a6", 20)
rounded(d, (125, 80, 961, 608), CREAM, 18)
d.line((125, 132, 961, 132), fill="#dce2d3", width=2)
for x in (151, 168, 185):
    d.ellipse((x, 102, x + 7, 109), fill="#b1c19e")
d.text((215, 96), "PORTFOLIO / 01", font=font(13), fill="#89987c")
for x in (746, 811, 876):
    rounded(d, (x, 103, x + 42, 109), "#a7b697", 3)
d.text((169, 176), "LEARN. CREATE.", font=font(11, True), fill="#889c75")
d.text((166, 210), "Ideas into", font=font(44, True), fill=GREEN)
d.text((166, 267), "real things.", font=font(44, True), fill=GREEN)
for y, length in ((344, 250), (363, 270), (382, 199)):
    rounded(d, (169, y, 169 + length, y + 5), "#bdc7b0", 2)
rounded(d, (168, 418, 328, 455), GREEN, 6)
d.text((188, 427), "EXPLORE WORK", font=font(11, True), fill=CREAM)
rounded(d, (557, 176, 916, 460), "#e3e9d7", 12)
d.ellipse((607, 220, 866, 479), fill="#afc49a")
d.rectangle((557, 380, 916, 460), fill="#bdccac")
d.polygon([(570, 460), (736, 244), (916, 460)], fill=GREEN)
d.ellipse((761, 215, 824, 278), fill="#f2ebd0")
for x, shade in ((168, "#e6d4b6"), (423, "#c5d3b5"), (678, "#dce3d0")):
    rounded(d, (x, 500, x + 235, 563), shade, 8)
star(d, 1013, 589, 30, GREEN, 4)
im.save(ASSETS / "design-card.png", optimize=True)

# Three isolated services linked through a private network.
im = Image.new("RGB", (1100, 700), "#e4e8db")
d = ImageDraw.Draw(im)
for x in range(40, 1100, 40):
    for y in range(40, 700, 40):
        d.ellipse((x, y, x + 2, y + 2), fill="#bdcbb0")
d.line((260, 380, 550, 380, 550, 275, 843, 275), fill="#92a77a", width=4)
d.line((550, 380, 843, 380, 843, 510), fill="#92a77a", width=4)
for x, y, label, shade in ((150, 235, "WORDPRESS", GREEN), (440, 130, "DATABASE", "#496a53"), (730, 365, "MAIL", "#71876a")):
    d.polygon([(x, y), (x + 34, y - 23), (x + 222, y - 23), (x + 188, y)], fill="#aabda0")
    d.polygon([(x + 188, y), (x + 222, y - 23), (x + 222, y + 127), (x + 188, y + 150)], fill="#284a38")
    rounded(d, (x, y, x + 188, y + 150), shade, 5)
    d.text((x + 21, y + 24), label, font=font(15, True), fill=CREAM)
    for j in range(3):
        rounded(d, (x + 21, y + 61 + j * 20, x + 166, y + 72 + j * 20), "#91a887", 3)
        d.ellipse((x + 27, y + 64 + j * 20, x + 32, y + 69 + j * 20), fill="#e3edca")
rounded(d, (402, 490, 653, 536), "#fbfaf1", 10)
d.text((429, 505), "ONE COMPOSE PROJECT", font=font(13, True), fill=GREEN)
d.text((75, 62), "ISOLATED SERVICES / CONNECTED IDEAS", font=font(13), fill="#829274")
star(d, 963, 119, 33, GREEN)
im.save(ASSETS / "container-card.png", optimize=True)

# A navigation sketch and code note.
im = Image.new("RGB", (1100, 700), "#e8dac2")
d = ImageDraw.Draw(im)
d.ellipse((-180, 390, 300, 870), fill="#d9c9ab")
paper = Image.new("RGBA", (520, 540), (0, 0, 0, 0))
p = ImageDraw.Draw(paper)
rounded(p, (14, 10, 500, 520), "#faf6ea", 12)
p.text((52, 48), "A LITTLE STRUCTURE.", font=font(15, True), fill="#8a8d72")
for y, length in ((110, 330), (139, 245), (168, 295)):
    rounded(p, (52, y, 52 + length, y + 9), "#c3c8af", 3)
rounded(p, (52, 235, 446, 300), "#d7dfc8", 8)
p.text((74, 257), "01   Portfolio", font=font(20, True), fill=GREEN)
rounded(p, (93, 318, 446, 383), "#e5e9da", 8)
p.text((117, 342), "Achievements", font=font(18), fill=GREEN)
p.line((72, 303, 72, 350, 90, 350), fill="#8eaa78", width=3)
rounded(p, (52, 403, 446, 467), "#e9e2ce", 8)
p.text((74, 425), "02   Journal", font=font(20, True), fill=GREEN)
paper = paper.rotate(6, resample=Image.Resampling.BICUBIC, expand=True)
im.paste(paper, (105, 73), paper)
d = ImageDraw.Draw(im)
rounded(d, (619, 191, 1000, 496), GREEN, 15)
d.text((654, 221), "<nav>", font=font(24), fill="#c3d49f")
d.text((680, 275), "ideas", font=font(24), fill="#e9eedb")
d.text((680, 319), "practice", font=font(24), fill="#e9eedb")
d.text((680, 363), "progress", font=font(24), fill="#e9eedb")
d.text((654, 424), "</nav>", font=font(24), fill="#c3d49f")
star(d, 936, 568, 34, GREEN)
im.save(ASSETS / "notes-card.png", optimize=True)


def workflow(t=0):
    im = Image.new("RGB", (1024, 576), "#203f33")
    d = ImageDraw.Draw(im)
    d.text((67, 51), "FROM REQUEST TO RESPONSE", font=font(13, True), fill="#b5c6a3")
    d.text((63, 94), "How a page comes to life.", font=font(37, True), fill=CREAM)
    d.line((177, 290, 847, 290), fill="#7a9370", width=3)
    labels = [(73, "BROWSER", "HTTP"), (407, "WORDPRESS", "PHP + APACHE"), (741, "MARIADB", "CONTENT")]
    for x, label, detail in labels:
        rounded(d, (x, 227, x + 210, 354), "#2c5140", 14, "#6e8860", 2)
        center = x + 105
        box = d.textbbox((0, 0), label, font=font(19, True))
        d.text((center - (box[2] - box[0]) / 2, 261), label, font=font(19, True), fill=CREAM)
        box = d.textbbox((0, 0), detail, font=font(11))
        d.text((center - (box[2] - box[0]) / 2, 304), detail, font=font(11), fill="#b7c99e")
    progress = (t % 8) / 4
    forward = progress <= 1
    x = 177 + 670 * (progress if forward else 2 - progress)
    y = 387
    d.line((177, y, 847, y), fill="#58764d", width=2)
    d.ellipse((x - 8, y - 8, x + 8, y + 8), fill="#dfeea5")
    text = "1. Request and database query" if forward else "2. Content and page response"
    d.text((280, 438), text, font=font(18), fill="#dce7cd")
    d.text((67, 525), "WORDPRESS LAB  /  ORIGINAL SILENT ANIMATION", font=font(10), fill="#91a584")
    return im


workflow().save(ASSETS / "workflow.png", optimize=True)
command = ["ffmpeg", "-hide_banner", "-loglevel", "error", "-y", "-f", "rawvideo", "-pix_fmt", "rgb24", "-s", "1024x576", "-r", "24", "-i", "pipe:0", "-an", "-c:v", "libx264", "-crf", "25", "-preset", "fast", "-pix_fmt", "yuv420p", "-movflags", "+faststart", str(ASSETS / "workflow.mp4")]
process = subprocess.Popen(command, stdin=subprocess.PIPE)
for frame in range(8 * 24):
    process.stdin.write(workflow(frame / 24).tobytes())
process.stdin.close()
if process.wait() != 0:
    raise SystemExit("FFmpeg failed")
print("Created 4 original PNG diagrams and an 8-second MP4.")
