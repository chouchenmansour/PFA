# Tests fonctionnels Sahtek

## Comptes de test

Le script `script/create_functional_accounts.php` cree les comptes suivants dans la base locale `sahtek`.

- Patient: `functional.patient@sahtek.test` / `Test12345`
- Admin: `functional.admin@sahtek.test` / `Test12345`
- Medecin approuve: `functional.doctor@sahtek.test` / `Test12345`
- Secretaire: `functional.secretary@sahtek.test` / `Test12345`
- Medecin en attente: `functional.pending.doctor@sahtek.test` / `Test12345`

## Scenarios executes avec captures

| ID | Nom | Scenario | Capture |
|---|---|---|---|
| FT-01 | Login page | Ouvrir la page de connexion. | `build/test-screenshots/functional/FT-01_login_page.png` |
| FT-02 | Login wrong password | Essayer un mot de passe incorrect. | `build/test-screenshots/functional/FT-02_login_wrong_password.png` |
| FT-03 | Patient dashboard | Connecter un patient valide. | `build/test-screenshots/functional/FT-03_patient_dashboard.png` |
| FT-04 | Register patient form | Ouvrir le formulaire inscription. | `build/test-screenshots/functional/FT-04_register_patient_form.png` |
| FT-05 | Admin dashboard | Connecter un admin local valide. | `build/test-screenshots/functional/FT-05_admin_dashboard.png` |
| FT-06 | Doctor dashboard | Connecter un medecin approuve. | `build/test-screenshots/functional/FT-06_doctor_dashboard.png` |
| FT-07 | Secretary dashboard | Connecter une secretaire de secteur. | `build/test-screenshots/functional/FT-07_secretary_dashboard.png` |
| FT-08 | Pending doctor blocked | Connecter un medecin non valide. | `build/test-screenshots/functional/FT-08_pending_doctor_blocked.png` |
