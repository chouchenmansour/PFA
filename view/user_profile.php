<?php
session_start();

require_once '../config/database.php';

if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'PATIENT') {
    header("Location: login.php?error=not_logged_in");
    exit();
}

$patient_id = (int)$_SESSION['id'];

$stmt = $db->prepare("SELECT * FROM utilisateurs WHERE id = ? AND role = 'PATIENT' LIMIT 1");
$stmt->execute([$patient_id]);
$patient = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$patient) {
    session_destroy();
    header("Location: login.php?error=account_not_found");
    exit();
}

$name_parts = explode(' ', $patient['nom'], 2);
$patient_prenom = $name_parts[0] ?? '';
$patient_nom = $name_parts[1] ?? '';

$errors      = [];
$success_msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'update_profile';

    if ($action === 'update_profile') {
        $nom       = trim($_POST['nom']       ?? '');
        $prenom    = trim($_POST['prenom']    ?? '');
        $telephone = trim($_POST['telephone'] ?? '');

        if (empty($nom) || empty($prenom)) {
            $errors['nom'] = "Le nom et le prénom sont obligatoires.";
        }

        if (empty($errors)) {
            $nom_complet = $prenom . ' ' . $nom;

            $stmt = $db->prepare("
                UPDATE utilisateurs
                SET nom = :nom, telephone = :tel
                WHERE id = :id AND role = 'PATIENT'
            ");
            $stmt->execute([
                ':nom' => $nom_complet,
                ':tel' => $telephone,
                ':id'  => $patient_id
            ]);

            $_SESSION['nom'] = $nom_complet;
            $patient['nom'] = $nom_complet;
            $patient['telephone'] = $telephone;
            $patient_prenom = $prenom;
            $patient_nom = $nom;

            $success_msg = "Vos informations ont été mises à jour avec succès.";
        }
    }

    if ($action === 'change_password') {
        $current_pwd  = $_POST['current_password']  ?? '';
        $new_pwd      = $_POST['new_password']       ?? '';
        $confirm_pwd  = $_POST['confirm_new_password'] ?? '';

        if (empty($current_pwd) || !password_verify($current_pwd, $patient['mot_de_passe'])) {
            $errors['current_password'] = "Mot de passe actuel incorrect.";
        }

        if (empty($new_pwd) || strlen($new_pwd) < 8) {
            $errors['new_password'] = "Minimum 8 caractères.";
        } elseif ($new_pwd === $current_pwd) {
            $errors['new_password'] = "Le nouveau mot de passe doit être différent de l'ancien.";
        } elseif ($new_pwd !== $confirm_pwd) {
            $errors['confirm_new_password'] = "Les mots de passe ne correspondent pas.";
        }

        if (empty($errors)) {
            $hashed = password_hash($new_pwd, PASSWORD_BCRYPT);
            $db->prepare("UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?")->execute([$hashed, $patient_id]);
            $success_msg = "Mot de passe modifié avec succès.";
        }
    }
}

function val($val): string {
    return htmlspecialchars($val ?? '', ENT_QUOTES, 'UTF-8');
}
function hasErr(array $e, string $k): string {
    return isset($e[$k]) ? 'is-invalid' : '';
}
function showErr(array $e, string $k): string {
    return isset($e[$k])
        ? '<div class="invalid-feedback text-start ps-2">' . htmlspecialchars($e[$k], ENT_QUOTES, 'UTF-8') . '</div>'
        : '';
}

$previous_page = $_SERVER['HTTP_REFERER'] ?? 'patient_dashboard.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil | Sahtek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">
    <style>
        .profile-hero { padding: 140px 0 40px; }
        .avatar-circle {
            width: 100px; height: 100px; border-radius: 50%;
            background: linear-gradient(135deg, var(--fresh-mint, #2dd4bf), #0b3b5f);
            display: flex; align-items: center; justify-content: center;
            font-size: 2.5rem; color: white; font-weight: 700;
            border: 4px solid white;
            box-shadow: 0 8px 20px rgba(0,0,0,.12);
            margin: 0 auto;
        }
        .nav-tabs .nav-link { border: none; color: #6c757d; font-weight: 500; padding: .75rem 1.5rem; border-radius: 50px !important; }
        .nav-tabs .nav-link.active { background: var(--fresh-mint, #2dd4bf); color: white; }
        .nav-tabs { border: none; gap: .5rem; }
        .tab-content { padding-top: 1.5rem; }
        .invalid-feedback { font-size: .82rem; }
        .pwd-rules { font-size: .8rem; color: #6c757d; margin-top: .35rem; line-height: 1.7; }
        .pwd-rule { opacity: .5; transition: opacity .2s; margin-right: .5rem; }
        .pwd-rule.ok { opacity: 1; color: #1bb3a0; }
        .strength-bar { height: 5px; border-radius: 3px; transition: width .3s, background .3s; }
    </style>
</head>
<body>

<div class="bg-blobs">
    <div class="blob blob-1"></div><div class="blob blob-2"></div><div class="blob blob-3"></div>
</div>

<nav class="navbar navbar-expand-lg glass-panel fixed-top py-3">
    <div class="container">
        <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="patient_dashboard.php">
            <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
        </a>
        <div class="d-flex align-items-center gap-3">
            <a href="<?= htmlspecialchars($previous_page, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-light rounded-pill border-0 shadow-sm px-3 d-inline-flex align-items-center gap-2">
                <i class="bi bi-arrow-left"></i> Retour
            </a>
            <a class="btn btn-outline-danger rounded-pill px-4" href="logout.php">
                <i class="bi bi-box-arrow-right me-2"></i>Déconnexion
            </a>
        </div>
    </div>
</nav>

<div class="profile-hero text-center animate-slide-up">
    <div class="container">
        <div class="avatar-circle mb-3">
            <?= mb_strtoupper(mb_substr($patient_prenom, 0, 1) . mb_substr($patient_nom, 0, 1)) ?>
        </div>
        <h2 class="fw-bold brand-text mt-3 mb-1">
            <?= val($patient['nom']) ?>
        </h2>
        <p class="text-muted">
            <i class="bi bi-envelope me-1"></i><?= val($patient['email']) ?>
        </p>
    </div>
</div>

<div class="container mb-5 pb-5 position-relative" style="z-index:10;">
    <div class="row justify-content-center">
        <div class="col-lg-8 animate-slide-up" style="animation-delay:.2s;">

            <?php if ($success_msg): ?>
            <div class="alert alert-success rounded-4 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-check-circle-fill fs-5"></i><?= htmlspecialchars($success_msg, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-4 shadow-sm mb-4 d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-5"></i>Corrigez les erreurs dans le formulaire.
            </div>
            <?php endif; ?>

            <div class="glass-card p-4 p-md-5">
                <ul class="nav nav-tabs mb-2" id="profileTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= (empty($errors) || isset($errors['nom']) || isset($errors['prenom']) || isset($errors['telephone'])) && (!isset($errors['current_password']) && !isset($errors['new_password'])) ? 'active' : '' ?>" id="info-tab" data-bs-toggle="tab" data-bs-target="#tab-info" type="button" role="tab"><i class="bi bi-person me-2"></i>Mes informations</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link <?= (isset($errors['current_password']) || isset($errors['new_password']) || isset($errors['confirm_new_password'])) ? 'active' : '' ?>" id="pwd-tab" data-bs-toggle="tab" data-bs-target="#tab-pwd" type="button" role="tab"><i class="bi bi-lock me-2"></i>Mot de passe</button>
                    </li>
                </ul>

                <div class="tab-content" id="profileTabsContent">
                    <div class="tab-pane fade <?= (!isset($errors['current_password']) && !isset($errors['new_password'])) ? 'show active' : '' ?>" id="tab-info" role="tabpanel">
                        <form method="POST" action="user_profile.php" novalidate>
                            <input type="hidden" name="action" value="update_profile">
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" style="font-size:.85rem;">Nom <span class="text-danger">*</span></label>
                                    <input type="text" name="nom" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'nom') ?>" style="border-radius:18px;" value="<?= val($patient_nom) ?>">
                                    <?= showErr($errors, 'nom') ?>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-medium" style="font-size:.85rem;">Prénom <span class="text-danger">*</span></label>
                                    <input type="text" name="prenom" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'prenom') ?>" style="border-radius:18px;" value="<?= val($patient_prenom) ?>">
                                    <?= showErr($errors, 'prenom') ?>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-medium" style="font-size:.85rem;">Adresse e-mail <span class="badge bg-light text-muted fw-normal ms-1" style="font-size:.75rem;">Non modifiable</span></label>
                                <input type="email" class="form-control bg-light border-0 py-3 text-muted" style="border-radius:18px;" value="<?= val($patient['email']) ?>" readonly disabled>
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-medium" style="font-size:.85rem;">Téléphone</label>
                                <input type="tel" name="telephone" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'telephone') ?>" style="border-radius:18px;" value="<?= val($patient['telephone']) ?>">
                                <?= showErr($errors, 'telephone') ?>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 py-3 rounded-pill shadow-sm" style="font-size:1.05rem;"><i class="bi bi-floppy me-2"></i>Enregistrer les modifications</button>
                        </form>
                    </div>

                    <div class="tab-pane fade <?= (isset($errors['current_password']) || isset($errors['new_password']) || isset($errors['confirm_new_password'])) ? 'show active' : '' ?>" id="tab-pwd" role="tabpanel">
                        <form method="POST" action="user_profile.php" novalidate>
                            <input type="hidden" name="action" value="change_password">
                            <div class="mb-3">
                                <label class="form-label fw-medium" style="font-size:.85rem;">Mot de passe actuel <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <input type="password" name="current_password" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'current_password') ?>" style="border-radius:18px; padding-right:3rem;">
                                    <button type="button" class="btn btn-link position-absolute end-0 top-50 translate-middle-y pe-3 text-muted toggle-pwd" tabindex="-1"><i class="bi bi-eye"></i></button>
                                </div>
                                <?= showErr($errors, 'current_password') ?>
                            </div>
                            <div class="mb-2">
                                <label class="form-label fw-medium" style="font-size:.85rem;">Nouveau mot de passe <span class="text-danger">*</span></label>
                                <div class="position-relative">
                                    <input type="password" name="new_password" id="newPwdInput" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'new_password') ?>" style="border-radius:18px; padding-right:3rem;">
                                    <button type="button" class="btn btn-link position-absolute end-0 top-50 translate-middle-y pe-3 text-muted toggle-pwd" tabindex="-1"><i class="bi bi-eye"></i></button>
                                </div>
                                <?= showErr($errors, 'new_password') ?>
                            </div>
                            <div class="mb-4">
                                <label class="form-label fw-medium" style="font-size:.85rem;">Confirmer le nouveau mot de passe <span class="text-danger">*</span></label>
                                <input type="password" name="confirm_new_password" class="form-control bg-light border-0 py-3 <?= hasErr($errors, 'confirm_new_password') ?>" style="border-radius:18px;">
                                <?= showErr($errors, 'confirm_new_password') ?>
                            </div>
                            <button type="submit" class="btn btn-warning w-100 py-3 rounded-pill shadow-sm text-white" style="font-size:1.05rem;"><i class="bi bi-lock me-2"></i>Modifier le mot de passe</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.toggle-pwd').forEach(btn => {
    btn.addEventListener('click', () => {
        const inp = btn.previousElementSibling.tagName === 'INPUT' ? btn.previousElementSibling : btn.parentElement.querySelector('input[type]');
        const ico = btn.querySelector('i');
        if (inp.type === 'password') { inp.type = 'text'; ico.className = 'bi bi-eye-slash'; } 
        else { inp.type = 'password'; ico.className = 'bi bi-eye'; }
    });
});
</script>
</body>
</html>