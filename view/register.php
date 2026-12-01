<?php
// view/register.php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';

$cnx = $db;

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function table_exists(PDO $db, string $table): bool
{
    try {
        $stmt = $db->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function column_exists(PDO $db, string $table, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }

    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function first_existing_column(PDO $db, string $table, array $candidates): ?string
{
    foreach ($candidates as $column) {
        if (column_exists($db, $table, $column)) {
            return $column;
        }
    }

    return null;
}

function sahtek_normalize_role($role): string
{
    $role = strtoupper(trim((string) $role));
    $role = str_replace(['-', ' '], '_', $role);

    if ($role === 'SUPERADMIN') {
        return 'SUPER_ADMIN';
    }

    return $role;
}

function sahtek_dashboard_for_role($role): ?string
{
    return match (sahtek_normalize_role($role)) {
        'SUPER_ADMIN' => 'super_admin_dashboard.php',
        'ADMIN'       => 'admin_dashboard.php',
        'MEDECIN'     => 'doctor_dashboard.php',
        'SECRETAIRE'  => 'secretaire_dashboard.php',
        'PATIENT'     => 'patient_dashboard.php',
        default       => null,
    };
}

function upload_doctor_document(array $file, string $uploadDirAbsolute, string $uploadDirRelative): array
{
    if (!isset($file['error']) || is_array($file['error'])) {
        return ['ok' => false, 'error' => "Fichier invalide.", 'path' => null];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => "Le document médical est obligatoire pour l'inscription médecin.", 'path' => null];
    }

    if ($file['size'] > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => "Le document ne doit pas dépasser 5 Mo.", 'path' => null];
    }

    $tmpPath = $file['tmp_name'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);

    $allowed = [
        'image/jpeg'      => 'jpg',
        'image/png'       => 'png',
        'image/webp'      => 'webp',
        'application/pdf' => 'pdf',
    ];

    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => "Formats acceptés : JPG, PNG, WEBP ou PDF.", 'path' => null];
    }

    if (!is_dir($uploadDirAbsolute)) {
        if (!mkdir($uploadDirAbsolute, 0755, true) && !is_dir($uploadDirAbsolute)) {
            return ['ok' => false, 'error' => "Impossible de créer le dossier d'upload.", 'path' => null];
        }
    }

    $filename = 'doctor_doc_' . date('YmdHis') . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $destination = rtrim($uploadDirAbsolute, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;

    if (!move_uploaded_file($tmpPath, $destination)) {
        return ['ok' => false, 'error' => "Erreur lors de l'enregistrement du document.", 'path' => null];
    }

    return [
        'ok' => true,
        'error' => null,
        'path' => rtrim($uploadDirRelative, '/') . '/' . $filename,
    ];
}

// If already connected, route to the correct dashboard.
if (!empty($_SESSION['id']) && !empty($_SESSION['role'])) {
    $target = sahtek_dashboard_for_role($_SESSION['role']);
    if ($target !== null) {
        header('Location: ' . $target);
        exit();
    }
}

$passwordColumn = first_existing_column($cnx, 'utilisateurs', ['mot_de_passe', 'password', 'motdepasse']);

$hasTelephone           = column_exists($cnx, 'utilisateurs', 'telephone');
$hasPoste               = column_exists($cnx, 'utilisateurs', 'poste');
$hasSpecialite          = column_exists($cnx, 'utilisateurs', 'specialite');
$hasHopitalId           = column_exists($cnx, 'utilisateurs', 'hopital_id');
$hasSecteurId           = column_exists($cnx, 'utilisateurs', 'secteur_id');
$hasActif               = column_exists($cnx, 'utilisateurs', 'actif');
$hasStatutDispo         = column_exists($cnx, 'utilisateurs', 'statut_dispo');
$hasVerificationStatus  = column_exists($cnx, 'utilisateurs', 'verification_status');
$hasDoctorDocumentPath  = column_exists($cnx, 'utilisateurs', 'doctor_document_path');
$hasMedicalFile         = column_exists($cnx, 'utilisateurs', 'medical_file');
$hasCreatedAtUser       = column_exists($cnx, 'utilisateurs', 'created_at');

$hasHopitalTable        = table_exists($cnx, 'hopital');
$hasSecteursTable       = table_exists($cnx, 'secteurs');
$hasSecteursHopitalId   = $hasSecteursTable && column_exists($cnx, 'secteurs', 'hopital_id');

$error = '';
$success = '';
$hospitals = [];
$secteurs = [];

try {
    if ($hasHopitalTable) {
        $where = column_exists($cnx, 'hopital', 'statut') ? "WHERE statut = 'actif' OR statut IS NULL" : '';
        $stmt = $cnx->query("SELECT id, nom FROM hopital $where ORDER BY nom ASC");
        $hospitals = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }

    if ($hasSecteursTable) {
        $select = $hasSecteursHopitalId
            ? "SELECT id, nom, hopital_id FROM secteurs ORDER BY nom ASC"
            : "SELECT id, nom, NULL AS hopital_id FROM secteurs ORDER BY nom ASC";
        $stmt = $cnx->query($select);
        $secteurs = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
    }
} catch (PDOException $e) {
    $hospitals = [];
    $secteurs = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');
    $role = strtoupper(trim($_POST['role'] ?? 'PATIENT'));
    $telephone = trim($_POST['telephone'] ?? '');
    $hopitalId = isset($_POST['hopital_id']) && $_POST['hopital_id'] !== '' ? (int) $_POST['hopital_id'] : null;
    $secteurId = isset($_POST['secteur_id']) && $_POST['secteur_id'] !== '' ? (int) $_POST['secteur_id'] : null;
    $specialite = trim($_POST['specialite'] ?? '');

    if (!in_array($role, ['PATIENT', 'MEDECIN'], true)) {
        $role = 'PATIENT';
    }

    if ($passwordColumn === null) {
        $error = "L'inscription est temporairement indisponible.";
    } elseif ($nom === '') {
        $error = "Le nom complet est obligatoire.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Adresse email invalide.";
    } elseif (strlen($password) < 8) {
        $error = "Le mot de passe doit contenir au moins 8 caractères.";
    } elseif ($password !== $confirmPassword) {
        $error = "La confirmation du mot de passe ne correspond pas.";
    } elseif ($role === 'MEDECIN' && $hasHopitalId && empty($hopitalId)) {
        $error = "Le choix de l'hôpital est obligatoire pour un médecin.";
    } elseif ($role === 'MEDECIN' && $hasSecteurId && $hasSecteursTable && empty($secteurId)) {
        $error = "Le choix du secteur est obligatoire pour un médecin.";
    } elseif ($role === 'MEDECIN' && !$hasVerificationStatus) {
        $error = "L'inscription médecin est temporairement indisponible.";
    } elseif ($role === 'MEDECIN' && !$hasActif) {
        $error = "L'inscription médecin est temporairement indisponible.";
    } else {
        try {
            $stmt = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email LIMIT 1");
            $stmt->execute([':email' => $email]);

            if ($stmt->fetchColumn()) {
                $error = "Cet email est déjà utilisé.";
            }

            if (!$error && $role === 'MEDECIN' && $hasHopitalId && $hopitalId !== null) {
                $stmtHospital = $cnx->prepare("SELECT id FROM hopital WHERE id = :id LIMIT 1");
                $stmtHospital->execute([':id' => $hopitalId]);

                if (!$stmtHospital->fetchColumn()) {
                    $error = "Hôpital invalide.";
                }
            }

            if (!$error && $role === 'MEDECIN' && $hasSecteurId && $hasSecteursTable && $secteurId !== null) {
                $scopeSql = $hasSecteursHopitalId
                    ? "SELECT id, nom FROM secteurs WHERE id = :sid AND hopital_id = :hid LIMIT 1"
                    : "SELECT id, nom FROM secteurs WHERE id = :sid LIMIT 1";

                $stmtSector = $cnx->prepare($scopeSql);
                $params = [':sid' => $secteurId];
                if ($hasSecteursHopitalId) {
                    $params[':hid'] = $hopitalId;
                }
                $stmtSector->execute($params);
                $sector = $stmtSector->fetch(PDO::FETCH_ASSOC);

                if (!$sector) {
                    $error = "Secteur invalide pour cet hôpital.";
                } elseif ($specialite === '' && !empty($sector['nom'])) {
                    $specialite = $sector['nom'];
                }
            }

            $documentPath = null;

            if (!$error && $role === 'MEDECIN') {
                $uploadColumnAvailable = $hasDoctorDocumentPath || $hasMedicalFile;

                if (!$uploadColumnAvailable) {
                    $error = "Ajoutez doctor_document_path ou medical_file dans utilisateurs avant l'inscription médecin.";
                } else {
                    $upload = upload_doctor_document(
                        $_FILES['doctor_document'] ?? [],
                        realpath(__DIR__ . '/..') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'doctor_documents',
                        '../uploads/doctor_documents'
                    );

                    if (!$upload['ok']) {
                        $error = $upload['error'];
                    } else {
                        $documentPath = $upload['path'];
                    }
                }
            }

            if (!$error) {
                $insertData = [
                    'nom' => $nom,
                    'email' => $email,
                    $passwordColumn => password_hash($password, PASSWORD_DEFAULT),
                    'role' => $role,
                ];

                if ($hasTelephone) {
                    $insertData['telephone'] = $telephone;
                }

                if ($hasSpecialite) {
                    $insertData['specialite'] = $role === 'MEDECIN' ? $specialite : null;
                }

                if ($hasPoste) {
                    $insertData['poste'] = $role === 'MEDECIN' ? 'Médecin en attente de validation' : null;
                }

                if ($hasHopitalId) {
                    $insertData['hopital_id'] = $role === 'MEDECIN' ? $hopitalId : null;
                }

                if ($hasSecteurId) {
                    $insertData['secteur_id'] = $role === 'MEDECIN' ? $secteurId : null;
                }

                if ($hasStatutDispo) {
                    $insertData['statut_dispo'] = $role === 'MEDECIN' ? 'INDISPONIBLE' : 'DISPONIBLE';
                }

                if ($hasActif) {
                    $insertData['actif'] = $role === 'MEDECIN' ? 0 : 1;
                }

                if ($hasVerificationStatus) {
                    $insertData['verification_status'] = $role === 'MEDECIN' ? 'PENDING' : null;
                }

                if ($hasDoctorDocumentPath) {
                    $insertData['doctor_document_path'] = $role === 'MEDECIN' ? $documentPath : null;
                } elseif ($hasMedicalFile) {
                    $insertData['medical_file'] = $role === 'MEDECIN' ? $documentPath : null;
                }

                if ($hasCreatedAtUser) {
                    $insertData['created_at'] = date('Y-m-d H:i:s');
                }

                $columns = array_keys($insertData);
                $columnSql = '`' . implode('`, `', $columns) . '`';
                $placeholderSql = ':' . implode(', :', $columns);

                $stmtInsert = $cnx->prepare("INSERT INTO utilisateurs ($columnSql) VALUES ($placeholderSql)");
                $stmtInsert->execute($insertData);

                if ($role === 'MEDECIN') {
                    $success = "Inscription médecin envoyée. Votre compte sera accessible après validation par l'admin local.";
                } else {
                    header('Location: login.php?registered=1');
                    exit();
                }
            }
        } catch (PDOException $e) {
            $error = "Erreur base de données : " . $e->getMessage();
        } catch (Throwable $e) {
            $error = "Erreur : " . $e->getMessage();
        }
    }
}

$selectedRole = strtoupper($_POST['role'] ?? 'PATIENT');
if (!in_array($selectedRole, ['PATIENT', 'MEDECIN'], true)) {
    $selectedRole = 'PATIENT';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscription | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            background: linear-gradient(135deg, #e8f8f5 0%, #f0f7ff 50%, #fef9ee 100%);
            overflow-x: hidden;
            padding: 32px 16px;
        }

        .bg-blobs {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
        }

        @keyframes floatBlob {
            0%   { transform: translate(0px, 0px) scale(1); }
            33%  { transform: translate(30px, -40px) scale(1.05); }
            66%  { transform: translate(-20px, 20px) scale(0.95); }
            100% { transform: translate(0px, 0px) scale(1); }
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: .20;
            animation: floatBlob 12s ease-in-out infinite alternate;
        }

        .blob-1 { width: 420px; height: 420px; background: #2dd4bf; top: -100px; left: -100px; }
        .blob-2 { width: 360px; height: 360px; background: #f59e0b; bottom: -80px; right: -80px; animation-duration: 16s; }
        .blob-3 { width: 300px; height: 300px; background: #0b3b5f; top: 48%; left: 40%; opacity: .08; }

        .register-card {
            width: 100%;
            max-width: 760px;
            padding: 2.4rem;
            background: rgba(255, 255, 255, 0.72);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.82);
            border-radius: 28px;
            box-shadow: 0 18px 54px rgba(11, 59, 95, 0.10);
            z-index: 5;
        }

        .role-switch {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            background: rgba(255,255,255,0.58);
            border: 1px solid rgba(11,59,95,0.07);
            padding: 8px;
            border-radius: 20px;
        }

        .role-option {
            border: 0;
            border-radius: 16px;
            background: transparent;
            padding: 12px;
            font-weight: 700;
            color: #64748b;
            transition: all .2s ease;
        }

        .role-option.active {
            background: linear-gradient(135deg, #0b3b5f, #2dd4bf);
            color: white;
            box-shadow: 0 10px 28px rgba(11,59,95,0.16);
        }

        .form-control,
        .form-select {
            border-radius: 14px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #2dd4bf !important;
            box-shadow: 0 0 0 3px rgba(45, 212, 191, 0.25) !important;
        }

        .btn-primary {
            background: linear-gradient(135deg, #0b3b5f, #2dd4bf);
            border: none;
            color: white;
        }

        .doctor-only {
            display: none;
        }

        body.role-medecin .doctor-only {
            display: block;
        }
    </style>
</head>
<body class="<?= $selectedRole === 'MEDECIN' ? 'role-medecin' : 'role-patient' ?>">
    <div class="sahtek-transition" aria-hidden="true">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>

    <div class="bg-blobs" aria-hidden="true">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <div class="register-card animate-slide-up">
        <div class="text-center mb-4">
            <div class="mx-auto mb-3 shadow-sm" style="width:78px;height:78px;border-radius:22px;background:white;color:#2dd4bf;display:flex;align-items:center;justify-content:center;font-size:2.4rem;border:2px solid rgba(45,212,191,0.2);">
                <i class="bi bi-heart-pulse-fill"></i>
            </div>
            <h3 class="fw-bold mb-1" style="color:#0b3b5f;">Créer un compte Sahtek</h3>
            <p class="text-muted mb-0">Les médecins doivent fournir un document justificatif et attendre la validation de l'admin local.</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger rounded-4">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success rounded-4">
                <i class="bi bi-check-circle-fill me-2"></i><?= e($success) ?>
                <div class="mt-2">
                    <a href="login.php" class="fw-bold text-success">Retour à la connexion</a>
                </div>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" enctype="multipart/form-data" id="registerForm">
            <input type="hidden" name="role" id="roleInput" value="<?= e($selectedRole) ?>">

            <div class="role-switch mb-4">
                <button type="button" class="role-option <?= $selectedRole === 'PATIENT' ? 'active' : '' ?>" data-role="PATIENT">
                    <i class="bi bi-person me-1"></i> Patient
                </button>
                <button type="button" class="role-option <?= $selectedRole === 'MEDECIN' ? 'active' : '' ?>" data-role="MEDECIN">
                    <i class="bi bi-heart-pulse me-1"></i> Médecin
                </button>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Nom complet</label>
                    <input type="text" name="nom" class="form-control bg-light border-0 py-3" required value="<?= e($_POST['nom'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Email</label>
                    <input type="email" name="email" class="form-control bg-light border-0 py-3" required value="<?= e($_POST['email'] ?? '') ?>">
                </div>

                <?php if ($hasTelephone): ?>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Téléphone</label>
                        <input type="text" name="telephone" class="form-control bg-light border-0 py-3" value="<?= e($_POST['telephone'] ?? '') ?>">
                    </div>
                <?php endif; ?>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Mot de passe</label>
                    <input type="password" name="password" class="form-control bg-light border-0 py-3" minlength="8" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label fw-semibold">Confirmer le mot de passe</label>
                    <input type="password" name="confirm_password" class="form-control bg-light border-0 py-3" minlength="8" required>
                </div>

                <div class="col-12 doctor-only">
                    <div class="alert alert-info rounded-4 mb-0">
                        <i class="bi bi-shield-check me-1"></i>
                        Après inscription, votre compte médecin restera en attente jusqu'à validation par l'admin local de l'hôpital.
                    </div>
                </div>

                <?php if ($hasHopitalId): ?>
                    <div class="col-md-6 doctor-only">
                        <label class="form-label fw-semibold">Hôpital</label>
                        <select name="hopital_id" id="hopitalSelect" class="form-select bg-light border-0 py-3" data-required-doctor="1">
                            <option value="">Choisir un hôpital</option>
                            <?php foreach ($hospitals as $hospital): ?>
                                <option value="<?= e($hospital['id']) ?>" <?= (string)($_POST['hopital_id'] ?? '') === (string)$hospital['id'] ? 'selected' : '' ?>>
                                    <?= e($hospital['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>

                <?php if ($hasSecteurId && $hasSecteursTable): ?>
                    <div class="col-md-6 doctor-only">
                        <label class="form-label fw-semibold">Secteur / spécialité</label>
                        <select name="secteur_id" id="secteurSelect" class="form-select bg-light border-0 py-3" data-required-doctor="1">
                            <option value="">Choisir un secteur</option>
                            <?php foreach ($secteurs as $secteur): ?>
                                <option value="<?= e($secteur['id']) ?>"
                                        data-hopital="<?= e($secteur['hopital_id'] ?? '') ?>"
                                        <?= (string)($_POST['secteur_id'] ?? '') === (string)$secteur['id'] ? 'selected' : '' ?>>
                                    <?= e($secteur['nom']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif ($hasSpecialite): ?>
                    <div class="col-md-6 doctor-only">
                        <label class="form-label fw-semibold">Spécialité</label>
                        <input type="text" name="specialite" class="form-control bg-light border-0 py-3" value="<?= e($_POST['specialite'] ?? '') ?>" placeholder="Ex: Cardiologie">
                    </div>
                <?php endif; ?>

                <div class="col-12 doctor-only">
                    <label class="form-label fw-semibold">Document justificatif</label>
                    <input type="file" name="doctor_document" id="doctorDocument" class="form-control bg-light border-0 py-3" accept=".jpg,.jpeg,.png,.webp,.pdf" data-required-doctor="1">
                    <div class="form-text">Carte professionnelle, diplôme, attestation ou document administratif. Formats : JPG, PNG, WEBP, PDF. Max 5 Mo.</div>
                </div>
            </div>

            <button class="btn btn-primary w-100 py-3 mt-4 rounded-pill shadow-sm fw-semibold" type="submit">
                <i class="bi bi-person-plus me-2"></i>Créer le compte
            </button>

            <p class="text-muted small text-center mb-0 mt-4">
                Déjà inscrit ?
                <a href="login.php" class="fw-bold text-decoration-none" style="color:#2dd4bf;">Se connecter</a>
            </p>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        const roleInput = document.getElementById('roleInput');
        const roleButtons = document.querySelectorAll('.role-option');
        const hopitalSelect = document.getElementById('hopitalSelect');
        const secteurSelect = document.getElementById('secteurSelect');

        function setRole(role) {
            roleInput.value = role;
            document.body.classList.toggle('role-medecin', role === 'MEDECIN');
            document.body.classList.toggle('role-patient', role !== 'MEDECIN');

            roleButtons.forEach(button => {
                button.classList.toggle('active', button.dataset.role === role);
            });

            document.querySelectorAll('[data-required-doctor="1"]').forEach(input => {
                input.required = role === 'MEDECIN';
            });
        }

        function filterSectorsByHospital() {
            if (!hopitalSelect || !secteurSelect) return;

            const selectedHospital = hopitalSelect.value;
            let firstVisibleValue = '';

            Array.from(secteurSelect.options).forEach(option => {
                if (!option.value) {
                    option.hidden = false;
                    return;
                }

                const optionHospital = option.dataset.hopital || '';
                const visible = !optionHospital || !selectedHospital || optionHospital === selectedHospital;
                option.hidden = !visible;

                if (visible && firstVisibleValue === '') {
                    firstVisibleValue = option.value;
                }
            });

            const selectedOption = secteurSelect.options[secteurSelect.selectedIndex];
            if (selectedOption && selectedOption.hidden) {
                secteurSelect.value = '';
            }
        }

        roleButtons.forEach(button => {
            button.addEventListener('click', () => setRole(button.dataset.role));
        });

        if (hopitalSelect) {
            hopitalSelect.addEventListener('change', filterSectorsByHospital);
            filterSectorsByHospital();
        }

        setRole(roleInput.value || 'PATIENT');
    </script>
</body>
</html>
