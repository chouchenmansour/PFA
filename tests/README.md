# Tests Sahtek (pfa-main)

Organisation alignée sur le projet médical **Sahtek** (modèles + `controller/traitement.php`).

```
tests/
├── bootstrap.php              # Chargement model/ + traitement.php
├── Support/
│   └── DatabaseTestCase.php   # Base MySQL de test (sahtek_unit_test)
├── Unit/                      # Tests unitaires / métier isolé
│   ├── AuthAndUserTest.php
│   ├── MedicalWorkflowTest.php
│   ├── TraitementFunctionsTest.php
│   ├── RendezVousModelTest.php
│   ├── DisponibiliteModelTest.php
│   ├── NotificationModelTest.php
│   └── MedecinModelTest.php
└── Integration/               # Parcours métier multi-composants
    ├── PatientAuthIntegrationTest.php
    ├── RendezVousFlowIntegrationTest.php
    └── RobustnessIntegrationTest.php
```

## Commandes

```powershell
cd C:\xampp\htdocs\pfa-main

# Tous les tests (49)
composer test

# Unitaires seuls (40) — voir rapport PVT
php vendor\bin\phpunit --testsuite "Sahtek Unit Tests"

# Intégration seuls (11)
php vendor\bin\phpunit --testsuite "Sahtek Integration Tests"

# Couverture HTML (> 80 %)
composer test:coverage
# Puis ouvrir build/coverage/index.html
```

## Base de test

Variables optionnelles : `SAHTEK_TEST_DB_HOST`, `SAHTEK_TEST_DB_PORT` (défaut `3307`), `SAHTEK_TEST_DB_USER`, `SAHTEK_TEST_DB_PASS`, `SAHTEK_TEST_DB_NAME` (défaut `sahtek_unit_test`).

MySQL/XAMPP doit être démarré.

## Couverture cible

Périmètre PHPUnit : `model/` + `controller/traitement.php`  
Dernière mesure : **~99 % lignes**, **49 tests OK**.

## Rapports PVT / Final (comme pvt.pdf & final.pdf)

- [reports/pvt/RAPPORT-PVT-SAHTEK.md](../reports/pvt/RAPPORT-PVT-SAHTEK.md)
- [reports/final/RAPPORT-FINAL-SAHTEK.md](../reports/final/RAPPORT-FINAL-SAHTEK.md)
