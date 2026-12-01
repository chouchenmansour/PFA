# Plan de Validation des Tests (PVT)

**Projet PFE — Plateforme médicale Sahtek**  
**Répertoire :** `C:\xampp\htdocs\pfa-main`  
**Année universitaire :** 2025–2026  
**Date du document :** 22 mai 2026

---

## Table des matières

1. [Résumé exécutif](#résumé-exécutif)
2. [Objectifs du test](#1-objectifs-du-test)
3. [Portée des tests](#2-portée-des-tests)
4. [Planning de validation](#3-planning-de-validation)
5. [Équipe QA](#4-équipe-qa)
6. [Outils de test](#5-outils-de-test)
7. [Stratégie et types de tests](#6-stratégie-et-types-de-tests)
8. [Jeux d'essai](#7-jeux-dessai)
9. [Critères de validation](#8-critères-de-validation)
10. [Conclusion](#conclusion)
11. [Annexes](#annexes)

---

## Résumé exécutif

Ce document présente le **Plan de Validation des Tests (PVT)** du projet **Sahtek** : application web de gestion médicale (patients, médecins, rendez-vous, disponibilités, notifications) développée en **PHP 8.2 / MySQL** sous **XAMPP**, architecture **MVC** (`model/`, `controller/traitement.php`, `view/`).

### Description du projet

Sahtek permet :

- L'**authentification** sécurisée (patients, médecins, administrateurs)
- La **gestion des utilisateurs** et statistiques admin
- La **prise de rendez-vous** avec contrôle des créneaux
- La **gestion des disponibilités** médecins
- Les **notifications** métier (confirmation RDV, etc.)

### Périmètre de ce PVT

Ce PVT couvre les **tests automatisés PHPUnit 11** exécutés sur :

- Les **modèles** : `Patient`, `Medecin`, `RendezVous`, `Disponibilite`, `Notification`, `Utilisateur`, `Admin`
- Le **contrôleur métier** : `controller/traitement.php` (`ConnectUser`, `AddMedecin`, `getStats`, etc.)

Les tests sont organisés en **tests unitaires** (`tests/Unit/`) validés en phase PVT, puis complétés en phase finale par les **tests d'intégration** (`tests/Integration/`).

---

## 1. Objectifs du test

- Vérifier la conformité des **fonctions métier** avec les exigences (auth, RDV, disponibilités).
- Détecter les anomalies **avant démonstration PFE** et mise en production.
- Assurer les parcours critiques : connexion, inscription patient, création médecin, créneaux, conflits RDV.
- Garantir la **robustesse** (entrées vides, UTF-8, doublons email).
- Atteindre une **couverture de code ≥ 80 %** sur `model/` + `traitement.php`.

---

## 2. Portée des tests

### 2.1 Fonctionnalités incluses

| Domaine | Composants testés |
|---------|-------------------|
| Authentification | `ConnectUser`, hash mot de passe |
| Utilisateurs | `AddMedecin`, `getAllUsers`, `searchUsers`, `getUserById`, `getStats` |
| Patient | `register`, `getById`, `updateProfile`, `changePassword` |
| Rendez-vous | `RendezVous::estHeureDisponible` |
| Disponibilités | `save`, `delete`, `getByMedecin`, `existe` |
| Médecin | `getInfos`, `getProchainsRendezVous` |
| Notifications | `genererNotification` |
| Admin | `Admin::getStats` |

### 2.2 Fonctionnalités exclues (hors PVT automatisé)

- Interface graphique complète (`view/*.php`) — tests manuels navigateur
- API chat BFS (`controller/chat_api.php`)
- Tests de charge JMeter à grande échelle
- OWASP PTK / SQLMap sur l'UI web (campagnes manuelles optionnelles)

---

## 3. Planning de validation

| Phase | Activités | Période prévue |
|-------|-----------|----------------|
| Planification | Stratégie, modules critiques, PHPUnit | Avril 2026 |
| Conception | Cas de test, jeux d'essai `sahtek_unit_test` | Mai 2026 |
| Exécution PVT | Suite **Sahtek Unit Tests** (40 tests) | Mai 2026 |
| Exécution Final | Suite intégration + couverture | Mai 2026 |
| Rapport final | Rédaction + captures | 22 mai 2026 |

---

## 4. Équipe QA

| Rôle | Responsabilité |
|------|----------------|
| Responsable QA / PFE | Conception PVT, exécution PHPUnit, rapports |
| Développement | Correction anomalies, revue couverture |
| Encadrant | Validation protocole et critères de réussite |

---

## 5. Outils de test

| Outil | Usage |
|-------|--------|
| **PHPUnit 11.5** | Tests unitaires et intégration |
| **PHP 8.2.12** | Runtime |
| **Xdebug 3.5** | Couverture de code |
| **MySQL** (XAMPP, port 3307) | Base `sahtek_unit_test` isolée |
| **Composer** | `composer test`, `composer test:coverage` |

---

## 6. Stratégie et types de tests

### 6.1 Tests fonctionnels (unitaires automatisés)

**Objectif :** vérifier chaque règle métier isolée avec base de test reproductible (`DatabaseTestCase`).

#### Scénario TF-01 — Connexion patient valide

- **Précondition :** utilisateur `patient@test.local` / `Patient123` en base seed.
- **Étapes :**
  1. Appeler `ConnectUser($db, ['email' => 'patient@test.local', 'password' => 'Patient123'])`.
  2. Vérifier le tableau retourné.
- **Résultat attendu :** connexion réussie, `role = PATIENT`.
- **Priorité :** 1 — Critique  
- **Test PHPUnit :** `AuthAndUserTest::testConnectUserSuccess`

#### Scénario TF-02 — Connexion mot de passe incorrect

- **Précondition :** compte patient existant.
- **Étapes :** `ConnectUser` avec mauvais mot de passe.
- **Résultat attendu :** `false`.
- **Priorité :** 1 — Critique  
- **Test :** `AuthAndUserTest::testConnectUserWrongPassword`

#### Scénario TF-03 — Ajout médecin et hash mot de passe

- **Précondition :** email non utilisé.
- **Étapes :** `AddMedecin` avec mot de passe en clair.
- **Résultat attendu :** insertion OK, `password_verify` vrai en base.
- **Priorité :** 1 — Critique  
- **Test :** `AuthAndUserTest::testAddMedecinSuccess`

#### Scénario TF-04 — Email médecin dupliqué

- **Résultat attendu :** retour `'email_exists'`.
- **Priorité :** 2 — Importante  
- **Test :** `AuthAndUserTest::testAddMedecinDuplicateEmail`

#### Scénario TF-05 — Inscription patient

- **Résultat attendu :** ID créé, mot de passe hashé, getters `getPrenom` / `getNomFamille`.
- **Priorité :** 1 — Critique  
- **Test :** `AuthAndUserTest::testPatientRegisterHashesPasswordAndGetters`

#### Scénario TF-06 — Changement mot de passe patient

- **Résultat attendu :** succès si mot de passe actuel correct ; exception sinon.
- **Priorité :** 1 — Critique  
- **Tests :** `testPatientChangePasswordSuccess`, `testPatientChangePasswordWrongCurrent`

#### Scénario TF-07 — Créneau RDV occupé / libre

- **Résultat attendu :** `09:00` occupé aujourd'hui ; `09:30` libre ; RDV `ANNULE` ne bloque pas.
- **Priorité :** 1 — Critique  
- **Tests :** `RendezVousModelTest`, `MedicalWorkflowTest`

#### Scénario TF-08 — Disponibilité CRUD

- **Résultat attendu :** `save`, `existe`, `getByMedecin`, `delete` cohérents.
- **Priorité :** 1 — Critique  
- **Tests :** `MedicalWorkflowTest`, `DisponibiliteModelTest`

#### Scénario TF-09 — Notification non lue

- **Résultat attendu :** ligne `lu = 0`, type `RENDEZ_VOUS_ACCEPTE`.
- **Priorité :** 2 — Importante  
- **Test :** `NotificationModelTest`

#### Scénario TF-10 — Informations médecin

- **Résultat attendu :** spécialité, hôpital ; `false` si ID patient.
- **Priorité :** 2 — Importante  
- **Test :** `MedecinModelTest`

---

### 6.2 Tests de robustesse (prévus — exécution phase Final)

| ID | Scénario | Priorité |
|----|----------|----------|
| ROB-01 | Username / recherche avec caractères spéciaux | 2 |
| ROB-02 | Mot de passe très long | 2 |
| ROB-03 | Inscription UTF-8 (`Léïla Ben Ali`) | 2 |
| ROB-04 | ID produit / créneau invalide | 3 |

---

### 6.3 Tests de performance (unitaire)

| ID | Scénario | Seuil |
|----|----------|-------|
| PERF-01 | 500 × `getAvailableProducts` logique métier | < 500 ms (fake DB) |

*Note : pour Sahtek, la perf est mesurée sur les requêtes modèle les plus sollicitées.*

---

## 7. Jeux d'essai

Base dédiée recréée à chaque test :

| Table | Données seed |
|-------|----------------|
| `hopital` | Hopital Test, Tunis |
| `utilisateurs` | 1 patient, 2 médecins, 1 admin |
| `disponibilites` | 2 créneaux médecin id=2 |
| `rendez_vous` | 1 VALIDE + 1 ANNULE |

**Commande PVT :**

```powershell
cd C:\xampp\htdocs\pfa-main
composer test:unit
```

---

## 8. Critères de validation

### 8.1 Quand valider un test ?

- Toutes les assertions PHPUnit sont **vertes**
- Aucune régression sur la base `sahtek_unit_test`
- Le comportement correspond au **résultat attendu** du scénario

### 8.2 Attentes globales PVT

| Critère | Cible |
|---------|-------|
| Tests unitaires | **40/40 PASS** |
| Couverture (phase finale) | **≥ 80 %** lignes |
| Temps exécution | < 2 min (unitaires) |

---

## Conclusion

Le PVT Sahtek formalise **40 scénarios unitaires automatisés** couvrant l'authentification, les patients, les médecins, les rendez-vous, les disponibilités et les notifications. L'exécution et les **preuves** (captures console) sont documentées dans le [Rapport Final](../final/RAPPORT-FINAL-SAHTEK.md).

---

## Annexes

### Annexe A — Structure des tests unitaires

```
tests/Unit/
├── AuthAndUserTest.php
├── MedicalWorkflowTest.php
├── TraitementFunctionsTest.php
├── RendezVousModelTest.php
├── DisponibiliteModelTest.php
├── NotificationModelTest.php
└── MedecinModelTest.php
```

### Annexe B — Preuve d'exécution PVT (capture)

**Commande :** `vendor\bin\phpunit --testsuite "Sahtek Unit Tests"`

![Exécution PHPUnit — 40 tests OK](preuves/capture-01-phpunit-unit-ok.png)

*Figure B.1 — Résultat : OK (40 tests). Source : capture terminal du 22/05/2026.*

### Annexe C — Extrait console (texte)

Voir fichier : [`preuves/phpunit-unit-output.txt`](preuves/phpunit-unit-output.txt)

```
OK (40 tests, ...)
```
