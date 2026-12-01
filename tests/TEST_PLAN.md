# Plan de tests Sahtek — pfa-main

## Organisation

| Dossier | Rôle | Tests |
|---------|------|-------|
| `tests/Unit/` | Modèles + `traitement.php` | 40 |
| `tests/Integration/` | Parcours métier | 9 |
| `tests/Support/` | `DatabaseTestCase` (MySQL test) | — |

**Total : 49 tests — 124 assertions**

Rapports détaillés (structure `pvt.pdf` / `final.pdf`) :  
[`reports/pvt/RAPPORT-PVT-SAHTEK.md`](../reports/pvt/RAPPORT-PVT-SAHTEK.md) · [`reports/final/RAPPORT-FINAL-SAHTEK.md`](../reports/final/RAPPORT-FINAL-SAHTEK.md)

## Commandes

```powershell
composer test
composer test:unit
composer test:integration
composer test:coverage
```

## Scénarios unitaires

- **AuthAndUserTest** : ConnectUser, AddMedecin, getAllUsers, searchUsers, stats, Patient CRUD, Admin
- **MedicalWorkflowTest** : Disponibilite save/delete, RendezVous créneaux, Notification, Medecin
- **TraitementFunctionsTest** : edge cases traitement.php
- **RendezVousModelTest** : VALIDE / ANNULE / TERMINE / créneaux libres
- **DisponibiliteModelTest** : constructeur, getByMedecin, existe, delete
- **NotificationModelTest** : génération notifications
- **MedecinModelTest** : getInfos, getProchainsRendezVous

## Scénarios intégration

- **PatientAuthIntegrationTest** : register → login
- **RendezVousFlowIntegrationTest** : dispo → RDV → notification
- **RobustnessIntegrationTest** : UTF-8, entrées longues, recherche spéciale

## Couverture (model + traitement.php)

- **Lignes : ~99 %** (objectif > 80 % atteint)
- Rapport HTML : `build/coverage/index.html`

## Prérequis

MySQL XAMPP, port par défaut `3307` (voir `DatabaseTestCase.php`).
