# Preuves PVT — Sahtek

| Fichier | Description |
|---------|-------------|
| `capture-01-phpunit-unit-ok.png` | Capture terminal : **40 tests unitaires OK** |
| `phpunit-unit-output.txt` | Sortie TestDox complète (générée par PHPUnit) |

## Regénérer les preuves

```powershell
cd C:\xampp\htdocs\pfa-main
php vendor\bin\phpunit --testsuite "Sahtek Unit Tests" --testdox | Out-File -Encoding utf8 reports\pvt\preuves\phpunit-unit-output.txt
```

Puis faire une **capture d'écran** du terminal (Win+Shift+S) et remplacer `capture-01-phpunit-unit-ok.png` si besoin.
