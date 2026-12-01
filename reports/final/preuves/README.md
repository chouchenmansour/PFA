# Preuves Rapport Final — Sahtek

| Fichier | Description |
|---------|-------------|
| `capture-01-phpunit-coverage-ok.png` | **composer test:coverage** — 49 tests + 98,89 % lignes |
| `capture-02-phpunit-complet-ok.png` | **vendor\bin\phpunit** — 49 tests OK |
| `phpunit-complet-output.txt` | Sortie TestDox complète |
| `phpunit-integration-output.txt` | 9 tests intégration |
| `coverage-summary.txt` | Résumé texte couverture |

## Regénérer

```powershell
cd C:\xampp\htdocs\pfa-main
composer test:coverage
php vendor\bin\phpunit --testdox | Out-File -Encoding utf8 reports\final\preuves\phpunit-complet-output.txt
php vendor\bin\phpunit --testsuite "Sahtek Integration Tests" --testdox | Out-File -Encoding utf8 reports\final\preuves\phpunit-integration-output.txt
```

Rapport HTML couverture : ouvrir `build/coverage/index.html` et capturer le dashboard pour annexe PDF.
