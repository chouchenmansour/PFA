from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

BASE = Path(r"C:\xampp\htdocs\pfa-main\build\reports\pdf_pages")
OUT = Path(r"C:\xampp\htdocs\pfa-main\build\reports")


def font(size):
    path = Path(r"C:\Windows\Fonts\arial.ttf")
    return ImageFont.truetype(str(path), size) if path.exists() else ImageFont.load_default()


def make_sheet(folder, name):
    pages = sorted(folder.glob("page-*.png"))
    thumbs = []
    for p in pages:
        im = Image.open(p).convert("RGB")
        im.thumbnail((280, 400))
        thumbs.append((p, im.copy()))

    cols = 3
    rows = (len(thumbs) + cols - 1) // cols
    sheet = Image.new("RGB", (cols * 330, rows * 460 + 70), "white")
    draw = ImageDraw.Draw(sheet)
    draw.text((20, 20), name, fill=(20, 40, 80), font=font(28))

    for idx, (p, im) in enumerate(thumbs):
        x = (idx % cols) * 330 + 25
        y = (idx // cols) * 460 + 70
        sheet.paste(im, (x, y))
        draw.rectangle((x, y, x + im.width, y + im.height), outline=(180, 190, 200), width=2)
        draw.text((x, y + im.height + 8), p.stem, fill=(60, 60, 60), font=font(18))

    output = OUT / f"{name}_contact_sheet.png"
    sheet.save(output)
    print(output)


for folder in BASE.iterdir():
    if folder.is_dir():
        make_sheet(folder, folder.name)
