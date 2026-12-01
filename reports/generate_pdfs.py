#!/usr/bin/env python3
"""Generate professional PDF reports from Markdown (PVT + Final)."""
from __future__ import annotations

import re
import subprocess
import sys
from pathlib import Path

try:
    import markdown
except ImportError:
    subprocess.check_call([sys.executable, "-m", "pip", "install", "markdown", "-q"])
    import markdown

ROOT = Path(__file__).resolve().parent
CSS = ROOT / "assets" / "report-style.css"

HTML_SHELL = """<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <title>{title}</title>
  <link rel="stylesheet" href="file:///{css}">
</head>
<body>
  <div class="cover">
    <p class="cover-ministry">Ministère de l'Enseignement Supérieur et de la Recherche Scientifique</p>
    <p class="cover-uni">Université — Projet PFE</p>
    <h1 class="cover-title">{cover_title}</h1>
    <p class="cover-project">Plateforme médicale <strong>Sahtek</strong></p>
    <p class="cover-meta">Répertoire : C:\\xampp\\htdocs\\pfa-main</p>
    <p class="cover-meta">Année universitaire 2025–2026</p>
    <p class="cover-date">{date}</p>
  </div>
  <div class="content">
    {body}
  </div>
</body>
</html>
"""


def md_to_html(md_path: Path, cover_title: str, doc_title: str, date: str) -> str:
    text = md_path.read_text(encoding="utf-8")
    # Remove duplicate H1 (used on cover)
    text = re.sub(r"^#\s+.+\n", "", text, count=1)
    # Fix relative image paths to absolute file URLs
    base = md_path.parent.resolve()

    def repl_img(m: re.Match) -> str:
        alt, path = m.group(1), m.group(2)
        p = (base / path).resolve()
        if p.exists():
            return f'![{alt}](file:///{p.as_posix()})'
        return m.group(0)

    text = re.sub(r"!\[([^\]]*)\]\(([^)]+)\)", repl_img, text)
    # Fix md links to plain text for PDF
    text = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", text)

    body = markdown.markdown(
        text,
        extensions=["tables", "fenced_code", "nl2br", "sane_lists"],
    )
    css_uri = CSS.resolve().as_posix()
    return HTML_SHELL.format(
        title=doc_title,
        css=css_uri,
        cover_title=cover_title,
        date=date,
        body=body,
    )


def find_browser() -> list[str] | None:
    candidates = [
        Path(r"C:\Program Files\Google\Chrome\Application\chrome.exe"),
        Path(r"C:\Program Files (x86)\Google\Chrome\Application\chrome.exe"),
        Path(r"C:\Program Files\Microsoft\Edge\Application\msedge.exe"),
        Path(r"C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe"),
    ]
    for p in candidates:
        if p.exists():
            return [str(p)]
    return None


def html_to_pdf(html_path: Path, pdf_path: Path) -> None:
    browser = find_browser()
    if not browser:
        raise RuntimeError("Chrome ou Edge introuvable pour l'export PDF.")

    url = html_path.resolve().as_uri()
    cmd = browser + [
        "--headless=new",
        "--disable-gpu",
        "--no-pdf-header-footer",
        f"--print-to-pdf={pdf_path.resolve()}",
        url,
    ]
    subprocess.run(cmd, check=True, timeout=120)
    if not pdf_path.exists():
        raise RuntimeError(f"PDF non créé : {pdf_path}")


def build_one(md: Path, pdf: Path, cover: str, title: str, date: str) -> None:
    html = md_to_html(md, cover, title, date)
    html_path = pdf.with_suffix(".html")
    html_path.write_text(html, encoding="utf-8")
    html_to_pdf(html_path, pdf)
    print(f"OK  {pdf}")


def main() -> None:
    build_one(
        ROOT / "pvt" / "RAPPORT-PVT-SAHTEK.md",
        ROOT / "pvt" / "RAPPORT-PVT-SAHTEK.pdf",
        "Plan de Validation des Tests (PVT)",
        "Rapport PVT — Sahtek",
        "22 mai 2026",
    )
    build_one(
        ROOT / "final" / "RAPPORT-FINAL-SAHTEK.md",
        ROOT / "final" / "RAPPORT-FINAL-SAHTEK.pdf",
        "Rapport Final de Validation des Tests",
        "Rapport Final — Sahtek",
        "22 mai 2026",
    )
    # Copies Bureau (optionnel)
    desktop = Path.home() / "Desktop"
    copies = [
        ("pvt-sahtek.pdf", ROOT / "pvt" / "RAPPORT-PVT-SAHTEK.pdf"),
        ("pvt.pdf", ROOT / "pvt" / "RAPPORT-PVT-SAHTEK.pdf"),
        ("final-sahtek.pdf", ROOT / "final" / "RAPPORT-FINAL-SAHTEK.pdf"),
        ("final.pdf", ROOT / "final" / "RAPPORT-FINAL-SAHTEK.pdf"),
    ]
    if desktop.exists():
        for name, src in copies:
            if src.exists():
                dest = desktop / name
                dest.write_bytes(src.read_bytes())
                print(f"Copie Bureau : {dest}")


if __name__ == "__main__":
    main()
