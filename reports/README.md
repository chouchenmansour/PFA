# Rapports de validation — Projet Sahtek (pfa-main)

| Document | Markdown | PDF |
|----------|----------|-----|
| **PVT** | [`pvt/RAPPORT-PVT-SAHTEK.md`](pvt/RAPPORT-PVT-SAHTEK.md) | [`pvt/RAPPORT-PVT-SAHTEK.pdf`](pvt/RAPPORT-PVT-SAHTEK.pdf) |
| **Final** | [`final/RAPPORT-FINAL-SAHTEK.md`](final/RAPPORT-FINAL-SAHTEK.md) | [`final/RAPPORT-FINAL-SAHTEK.pdf`](final/RAPPORT-FINAL-SAHTEK.pdf) |

## Générer / régénérer les PDF

```powershell
cd C:\xampp\htdocs\pfa-main\reports
python generate_pdfs.py
```

Copies automatiques sur le Bureau : `pvt-sahtek.pdf` et `final-sahtek.pdf`

Mise en page : page de garde, tableaux, captures intégrées, style A4 professionnel (`assets/report-style.css`).

## Preuves archivées

- `pvt/preuves/` — sorties tests **unitaires**
- `final/preuves/` — sorties **complètes**, **intégration**, **couverture**, **captures PNG**
