# Rapport Final de Validation des Tests

**Projet PFE — Plateforme médicale Sahtek**  
**Répertoire :** `C:\xampp\htdocs\pfa-main`  
**Année universitaire :** 2025–2026  
**Date d'exécution :** 22 mai 2026

---

## Table des matières

1. [Introduction](#1-introduction)
2. [Méthodologie d'exécution des tests](#2-méthodologie-dexécution-des-tests)
3. [Rappel des objectifs de test](#3-rappel-des-objectifs-de-test)
4. [Résultats détaillés des tests](#4-résultats-détaillés-des-tests)
5. [Métriques qualité globales](#5-métriques-qualité-globales)
6. [Synthèse et recommandations](#6-synthèse-et-recommandations)
7. [Conclusion](#7-conclusion)
8. [Annexe — Captures et preuves](#8-annexe--captures-et-preuves)

---

## 1. Introduction

Ce document présente **l'exécution et les résultats réels** des activités de test définies dans le [Plan de Validation des Tests (PVT)](../pvt/RAPPORT-PVT-SAHTEK.md).

### Contexte du projet

**Sahtek** est une application de gestion de rendez-vous médicaux (patients, médecins, secrétariat, admin). Les tests automatisés ciblent la **logique métier PHP** (`model/` + `controller/traitement.php`) avec PHPUnit 11 sur environnement local **XAMPP**.

### Objectifs de ce rapport

- Présenter les tests **exécutés** (unitaires + intégration)
- Analyser les **résultats obtenus** et la **couverture de code**
- Documenter les **preuves** (captures terminal, sorties texte)
- Évaluer la **qualité** du système avant soutenance PFE

---

## 2. Méthodologie d'exécution des tests

### 2.1 Environnement de test

| Élément | Valeur |
|---------|--------|
| OS | Windows 10/11 |
| Serveur | XAMPP — Apache + MySQL |
| PHP | 8.2.12 |
| PHPUnit | 11.5.55 |
| Xdebug | 3.5.1 (couverture) |
| Base test | `sahtek_unit_test` (port **3307**) |
| Projet | `C:\xampp\htdocs\pfa-main` |

### 2.2 Outils utilisés

- **PHPUnit 11** — tests unitaires et intégration
- **Composer** — scripts `test`, `test:unit`, `test:integration`, `test:coverage`
- **Xdebug** — rapport HTML `build/coverage/`
- **PowerShell** — exécution et archivage des preuves

### 2.3 Approche d'exécution

| Type | Méthode | Nombre |
|------|---------|--------|
| Tests unitaires | PHPUnit `Sahtek Unit Tests` | **40** |
| Tests intégration | PHPUnit `Sahtek Integration Tests` | **9** |
| **Total** | `composer test` | **49** |

---

## 3. Rappel des objectifs de test

- Vérifier **ConnectUser**, inscription patient, ajout médecin.
- Valider **créneaux RDV** (occupé / libre / annulé).
- Tester **disponibilités** et **notifications**.
- Atteindre **≥ 80 %** de couverture sur le périmètre PHPUnit.

**Résultat global : objectifs atteints** (98,89 % lignes, 49/49 PASS).

---

## 4. Résultats détaillés des tests

### 4.1 Tests fonctionnels (unitaires)

Format : *Scénario → Résultat attendu → Résultat obtenu → Statut*

---

#### TF-01 — Connexion patient valide

- **Scénario :** `ConnectUser` avec identifiants seed.
- **Résultat attendu :** tableau utilisateur, rôle `PATIENT`.
- **Résultat obtenu :** Succès — email et rôle conformes.
- **Code :** `tests/Unit/AuthAndUserTest.php` — `testConnectUserSuccess`
- **Statut :** **PASS**

---

#### TF-02 — Connexion mot de passe incorrect

- **Résultat obtenu :** `false` — **PASS**

---

#### TF-03 — Connexion email inconnu

- **Résultat obtenu :** `false` — **PASS**

---

#### TF-04 — Ajout médecin + hash

- **Résultat obtenu :** médecin créé, `password_verify` OK — **PASS**

---

#### TF-05 — Email médecin dupliqué

- **Résultat obtenu :** `'email_exists'` — **PASS**

---

#### TF-06 — Statistiques et listes RDV

- **Résultat obtenu :** `getStats`, `getRdvPatient`, `getRdvMedecin` cohérents — **PASS**

---

#### TF-07 — Inscription patient

- **Résultat obtenu :** hash BCRYPT, getters nom/prénom — **PASS**

---

#### TF-08 — Profil et mot de passe patient

- **Résultat obtenu :** update OK ; exception si mauvais mot de passe actuel — **PASS**

---

#### TF-09 — Créneaux rendez-vous

- **Résultat obtenu :** créneau occupé rejeté ; annulé libère le slot — **PASS**

---

#### TF-10 — Disponibilités médecin

- **Résultat obtenu :** save / delete / existe conformes — **PASS**

---

#### TF-11 — Notifications

- **Résultat obtenu :** notification `lu=0` persistée — **PASS**

---

#### TF-12 — Fiche médecin

- **Résultat obtenu :** Cardiologie + Hopital Test ; false pour patient — **PASS**

---

#### TF-13 — Edge cases traitement.php

- **Scénario :** champs vides, recherche vide, trim nom médecin.
- **Résultat obtenu :** tous les cas gérés sans crash — **PASS**  
- **Tests :** `TraitementFunctionsTest` (7 tests)

---

### 4.2 Tests d'intégration

#### INT-01 — Parcours inscription + connexion patient

- **Scénario :** `Patient::register` puis `ConnectUser`.
- **Résultat obtenu :** parcours complet OK — **PASS**  
- **Test :** `PatientAuthIntegrationTest::testRegisterThenConnectPatient`

#### INT-02 — Mauvais mot de passe après inscription

- **Statut :** **PASS**

#### INT-03 — Chaîne disponibilité → RDV → conflit

- **Scénario :** ajout créneau, réservation, créneau suivant libre.
- **Résultat obtenu :** conflit détecté sur même heure — **PASS**  
- **Test :** `RendezVousFlowIntegrationTest::testBookNewSlotAfterAddingAvailability`

#### INT-04 — Notification après validation RDV

- **Statut :** **PASS**

#### INT-05 — Liste prochains RDV médecin

- **Statut :** **PASS**

#### INT-06 — Robustesse (4 tests)

| ID | Scénario | Statut |
|----|----------|--------|
| ROB-01 | Recherche caractères spéciaux | PASS |
| ROB-02 | Mot de passe 5000 caractères | PASS |
| ROB-03 | UTF-8 inscription | PASS |
| ROB-04 | Date invalide disponibilité | PASS |

---

### 4.3 Couverture de code (PHPUnit + Xdebug)

**Commande :** `composer test:coverage`

| Métrique | Résultat | Objectif |
|----------|----------|----------|
| **Lignes** | **98,89 %** (178/180) | ≥ 80 % |
| **Méthodes** | **91,67 %** (22/24) | ≥ 80 % |
| **Classes** | **85,71 %** (6/7) | ≥ 80 % |

**Détail par classe :**

| Classe | Lignes |
|--------|--------|
| Admin | 100 % |
| Disponibilite | 100 % |
| Medecin | 100 % |
| Notification | 100 % |
| RendezVous | 100 % |
| Utilisateur | 100 % |
| Patient | 96,23 % |

**Preuve visuelle :**

![Couverture PHPUnit — 98,89 % lignes](preuves/capture-01-phpunit-coverage-ok.png)

*Figure 4.1 — Sortie `composer test:coverage` : OK (49 tests, 124 assertions), couverture 98,89 %.*

Fichier texte : [`preuves/coverage-summary.txt`](preuves/coverage-summary.txt)  
Rapport HTML : `build/coverage/index.html`

---

### 4.4 Tableau récapitulatif — Tests automatisés

| Suite | Tests | Assertions | Échecs | Statut |
|-------|-------|------------|--------|--------|
| Unit Tests | 40 | — | 0 | **PASS** |
| Integration Tests | 9 | — | 0 | **PASS** |
| **Total** | **49** | **124** | **0** | **PASS** |

---

## 5. Métriques qualité globales

| Indicateur | Valeur |
|------------|--------|
| Taux de réussite tests | **100 %** (49/49) |
| Couverture lignes | **98,89 %** |
| Temps exécution complet | ~30–76 s (selon machine) |
| Base de test | Isolée (`sahtek_unit_test`) |
| Régressions détectées | 0 |

---

## 6. Synthèse et recommandations

### 6.1 Bilan global

La campagne de tests automatisés Sahtek est **concluante** :

- Tous les scénarios PVT (unitaires) et Final (intégration) sont **PASS**
- La couverture dépasse largement le seuil **80 %**
- Les preuves sont **reproductibles** via Composer/PHPUnit

### 6.2 Recommandations

| Priorité | Recommandation |
|----------|----------------|
| 1 | Porter les 2 lignes non couvertes de `Patient` (méthodes restantes) |
| 2 | Étendre tests manuels sur `view/` (parcours secrétaire / admin) |
| 3 | Conserver `DatabaseTestCase` pour toute évolution schéma SQL |
| 4 | Intégrer `composer test` dans CI (GitHub Actions) si dépôt distant |

---

## 7. Conclusion

Le produit **Sahtek** satisfait les critères de validation définis dans le PVT. Les **49 tests PHPUnit** constituent une preuve objective de la qualité de la logique métier. Le rapport Final, associé aux captures et sorties console archivées, peut être joint au dossier PFE au même titre que les documents de référence `pvt.pdf` et `final.pdf`.

---

## 8. Annexe — Captures et preuves

### Annexe B.1 — Exécution complète (49 tests)

**Commande :**

```powershell
cd C:\xampp\htdocs\pfa-main
vendor\bin\phpunit
```

![PHPUnit complet — OK 49 tests](preuves/capture-02-phpunit-complet-ok.png)

*Figure B.1 — OK (49 tests, 124 assertions).*

Fichier texte : [`preuves/phpunit-complet-output.txt`](preuves/phpunit-complet-output.txt)

---

### Annexe B.2 — Couverture avec Xdebug

![Résumé couverture 98,89 %](preuves/capture-01-phpunit-coverage-ok.png)

---

### Annexe B.3 — Tests unitaires seuls (PVT)

```powershell
composer test:unit
```

Fichier : [`../pvt/preuves/phpunit-unit-output.txt`](../pvt/preuves/phpunit-unit-output.txt)  
Capture : [`../pvt/preuves/capture-01-phpunit-unit-ok.png`](../pvt/preuves/capture-01-phpunit-unit-ok.png)

---

### Annexe B.4 — Tests intégration seuls

```powershell
composer test:integration
```

Fichier : [`preuves/phpunit-integration-output.txt`](preuves/phpunit-integration-output.txt)

---

### Annexe A — Fichiers de tests (référence code)

| Scénario | Fichier |
|----------|---------|
| Auth / users | `tests/Unit/AuthAndUserTest.php` |
| Workflow médical | `tests/Unit/MedicalWorkflowTest.php` |
| RDV | `tests/Unit/RendezVousModelTest.php` |
| Intégration auth | `tests/Integration/PatientAuthIntegrationTest.php` |
| Intégration RDV | `tests/Integration/RendezVousFlowIntegrationTest.php` |
