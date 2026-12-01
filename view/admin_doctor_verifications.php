<?php
// view/admin_doctor_verifications.php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';
$cnx = $db;

if (!isset($_SESSION['id']) || strtoupper((string)($_SESSION['role'] ?? '')) !== 'ADMIN') {
    header('Location: login.php');
    exit();
}

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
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

function update_dynamic(PDO $db, string $table, array $data, string $whereSql, array $whereParams): bool
{
    if (empty($data)) {
        return false;
    }

    $sets = [];
    $params = [];

    foreach ($data as $column => $value) {
        $placeholder = ':set_' . $column;
        $sets[] = '`' . $column . '` = ' . $placeholder;
        $params[$placeholder] = $value;
    }

    foreach ($whereParams as $key => $value) {
        $params[$key] = $value;
    }

    $sql = "UPDATE `$table` SET " . implode(', ', $sets) . " WHERE " . $whereSql;
    $stmt = $db->prepare($sql);
    return $stmt->execute($params);
}

function redirect_with_msg(string $msg, string $filter = ''): void
{
    $url = 'admin_doctor_verifications.php?msg=' . urlencode($msg);
    if ($filter !== '') {
        $url .= '&filter=' . urlencode($filter);
    }
    header('Location: ' . $url);
    exit();
}

function initials_from_name($name, string $fallback = 'DR'): string
{
    $name = trim((string)$name);
    if ($name === '') {
        return $fallback;
    }

    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }

    return strtoupper(substr($name, 0, 2));
}

function normalize_verification_status($status): string
{
    $status = strtoupper(trim((string)$status));
    return in_array($status, ['PENDING', 'APPROVED', 'REJECTED'], true) ? $status : 'PENDING';
}

function status_badge(string $status): array
{
    return match ($status) {
        'APPROVED' => ['class' => 'bg-success text-white', 'label' => 'Approuvé', 'icon' => 'bi-patch-check-fill'],
        'REJECTED' => ['class' => 'bg-danger text-white', 'label' => 'Refusé', 'icon' => 'bi-x-octagon-fill'],
        default => ['class' => 'bg-warning text-dark', 'label' => 'En attente', 'icon' => 'bi-hourglass-split'],
    };
}

function document_is_image(string $path): bool
{
    $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?: $path, PATHINFO_EXTENSION));
    return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true);
}

function document_is_pdf(string $path): bool
{
    $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?: $path, PATHINFO_EXTENSION));
    return $ext === 'pdf';
}

$adminId = (int)$_SESSION['id'];
$msg = $_GET['msg'] ?? '';
$filter = strtoupper(trim((string)($_GET['filter'] ?? 'PENDING')));
if (!in_array($filter, ['PENDING', 'APPROVED', 'REJECTED', 'ALL'], true)) {
    $filter = 'PENDING';
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$hasHopitalTable = table_exists($cnx, 'hopital');
$hasSecteursTable = table_exists($cnx, 'secteurs');
$hasUserHopitalId = column_exists($cnx, 'utilisateurs', 'hopital_id');
$hasUserSecteurId = column_exists($cnx, 'utilisateurs', 'secteur_id');
$hasActif = column_exists($cnx, 'utilisateurs', 'actif');
$hasSpecialite = column_exists($cnx, 'utilisateurs', 'specialite');
$hasPoste = column_exists($cnx, 'utilisateurs', 'poste');
$hasTelephone = column_exists($cnx, 'utilisateurs', 'telephone');
$hasStatutDispo = column_exists($cnx, 'utilisateurs', 'statut_dispo');
$hasVerificationStatus = column_exists($cnx, 'utilisateurs', 'verification_status');
$hasDoctorDocumentPath = column_exists($cnx, 'utilisateurs', 'doctor_document_path');
$hasMedicalFile = column_exists($cnx, 'utilisateurs', 'medical_file');
$hasVerifiedBy = column_exists($cnx, 'utilisateurs', 'verified_by');
$hasVerifiedAt = column_exists($cnx, 'utilisateurs', 'verified_at');
$hasRejectionReason = column_exists($cnx, 'utilisateurs', 'rejection_reason');

$blockingError = '';
$admin = null;
$hopitalId = null;
$hopitalNom = 'Hôpital local';

if (!$hasUserHopitalId) {
    $blockingError = "La colonne utilisateurs.hopital_id est obligatoire pour l'Admin local.";
} elseif (!$hasVerificationStatus) {
    $blockingError = "La colonne utilisateurs.verification_status est obligatoire pour valider les médecins.";
} elseif (!$hasDoctorDocumentPath && !$hasMedicalFile) {
    $blockingError = "Ajoutez doctor_document_path ou medical_file dans utilisateurs pour stocker le document médecin.";
} else {
    $adminFields = ['id', 'nom', 'email', 'role', 'hopital_id'];
    if ($hasActif) {
        $adminFields[] = 'actif';
    }

    $selectAdmin = '`' . implode('`, `', $adminFields) . '`';
    $adminWhere = "id = :id AND role = 'ADMIN'";
    if ($hasActif) {
        $adminWhere .= " AND actif = 1";
    }

    $stmt = $cnx->prepare("SELECT $selectAdmin FROM utilisateurs WHERE $adminWhere LIMIT 1");
    $stmt->execute([':id' => $adminId]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        header('Location: login.php');
        exit();
    }

    if (empty($admin['hopital_id'])) {
        $blockingError = "Cet Admin local n'est rattaché à aucun hôpital.";
    } else {
        $hopitalId = (int)$admin['hopital_id'];
        $_SESSION['hopital_id'] = $hopitalId;

        if ($hasHopitalTable) {
            $stmt = $cnx->prepare("SELECT nom FROM hopital WHERE id = :id LIMIT 1");
            $stmt->execute([':id' => $hopitalId]);
            $name = $stmt->fetchColumn();
            if ($name !== false) {
                $hopitalNom = (string)$name;
            } else {
                $hopitalNom = 'Hôpital #' . $hopitalId;
            }
        } else {
            $hopitalNom = 'Hôpital #' . $hopitalId;
        }
    }
}

if (!$blockingError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $postedToken)) {
        redirect_with_msg('csrf', $filter);
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'verify_doctor') {
        $doctorId = (int)($_POST['doctor_id'] ?? 0);
        $decision = strtoupper(trim((string)($_POST['decision'] ?? '')));
        $reason = trim((string)($_POST['rejection_reason'] ?? ''));

        if ($doctorId <= 0 || !in_array($decision, ['APPROVED', 'REJECTED'], true)) {
            redirect_with_msg('invalid', $filter);
        }

        $stmt = $cnx->prepare("\n            SELECT id\n            FROM utilisateurs\n            WHERE id = :id\n              AND role = 'MEDECIN'\n              AND hopital_id = :hopital_id\n            LIMIT 1\n        ");
        $stmt->execute([
            ':id' => $doctorId,
            ':hopital_id' => $hopitalId
        ]);

        if (!$stmt->fetchColumn()) {
            redirect_with_msg('forbidden', $filter);
        }

        $data = ['verification_status' => $decision];

        if ($decision === 'APPROVED') {
            if ($hasActif) {
                $data['actif'] = 1;
            }
            if ($hasStatutDispo) {
                $data['statut_dispo'] = 'DISPONIBLE';
            }
            if ($hasVerifiedBy) {
                $data['verified_by'] = $adminId;
            }
            if ($hasVerifiedAt) {
                $data['verified_at'] = date('Y-m-d H:i:s');
            }
            if ($hasRejectionReason) {
                $data['rejection_reason'] = null;
            }
        }

        if ($decision === 'REJECTED') {
            if ($hasActif) {
                $data['actif'] = 0;
            }
            if ($hasStatutDispo) {
                $data['statut_dispo'] = 'INDISPONIBLE';
            }
            if ($hasVerifiedBy) {
                $data['verified_by'] = $adminId;
            }
            if ($hasVerifiedAt) {
                $data['verified_at'] = date('Y-m-d H:i:s');
            }
            if ($hasRejectionReason) {
                $data['rejection_reason'] = $reason !== '' ? $reason : 'Document refusé par l\'Admin local.';
            }
        }

        update_dynamic(
            $cnx,
            'utilisateurs',
            $data,
            "id = :where_id AND role = 'MEDECIN' AND hopital_id = :where_hopital_id",
            [':where_id' => $doctorId, ':where_hopital_id' => $hopitalId]
        );

        redirect_with_msg($decision === 'APPROVED' ? 'approved' : 'rejected', $decision === 'APPROVED' ? 'APPROVED' : 'REJECTED');
    }
}

$doctors = [];
$stats = [
    'PENDING' => 0,
    'APPROVED' => 0,
    'REJECTED' => 0,
    'TOTAL' => 0
];

if (!$blockingError) {
    foreach (['PENDING', 'APPROVED', 'REJECTED'] as $status) {
        $stmt = $cnx->prepare("\n            SELECT COUNT(*)\n            FROM utilisateurs\n            WHERE role = 'MEDECIN'\n              AND hopital_id = :hopital_id\n              AND verification_status = :status\n        ");
        $stmt->execute([
            ':hopital_id' => $hopitalId,
            ':status' => $status
        ]);
        $stats[$status] = (int)$stmt->fetchColumn();
    }

    $stats['TOTAL'] = $stats['PENDING'] + $stats['APPROVED'] + $stats['REJECTED'];

    $selectParts = [
        'u.id',
        'u.nom',
        'u.email',
        'u.role',
        'u.hopital_id',
        'u.verification_status'
    ];

    if ($hasSpecialite) $selectParts[] = 'u.specialite';
    if ($hasPoste) $selectParts[] = 'u.poste';
    if ($hasTelephone) $selectParts[] = 'u.telephone';
    if ($hasStatutDispo) $selectParts[] = 'u.statut_dispo';
    if ($hasActif) $selectParts[] = 'u.actif';
    if ($hasUserSecteurId) $selectParts[] = 'u.secteur_id';
    if ($hasDoctorDocumentPath) $selectParts[] = 'u.doctor_document_path';
    if ($hasMedicalFile) $selectParts[] = 'u.medical_file';
    if ($hasVerifiedBy) $selectParts[] = 'u.verified_by';
    if ($hasVerifiedAt) $selectParts[] = 'u.verified_at';
    if ($hasRejectionReason) $selectParts[] = 'u.rejection_reason';

    $joinSecteurs = '';
    if ($hasSecteursTable && $hasUserSecteurId) {
        $selectParts[] = 's.nom AS secteur_nom';
        $joinSecteurs = 'LEFT JOIN secteurs s ON s.id = u.secteur_id AND s.hopital_id = u.hopital_id';
    } else {
        $selectParts[] = 'NULL AS secteur_nom';
    }

    $where = "u.role = 'MEDECIN' AND u.hopital_id = :hopital_id";
    $params = [':hopital_id' => $hopitalId];

    if ($filter !== 'ALL') {
        $where .= " AND u.verification_status = :filter";
        $params[':filter'] = $filter;
    }

    $stmt = $cnx->prepare("\n        SELECT " . implode(', ', $selectParts) . "\n        FROM utilisateurs u\n        $joinSecteurs\n        WHERE $where\n        ORDER BY FIELD(u.verification_status, 'PENDING', 'REJECTED', 'APPROVED'), u.nom ASC\n    ");
    $stmt->execute($params);
    $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$messageMap = [
    'approved' => ['success', 'Médecin approuvé. Le compte est maintenant actif.'],
    'rejected' => ['warning', 'Médecin refusé. Le compte reste inactif.'],
    'invalid' => ['danger', 'Données invalides.'],
    'forbidden' => ['danger', 'Action refusée : ce médecin n’appartient pas à votre hôpital.'],
    'csrf' => ['danger', 'Session expirée. Rechargez la page puis réessayez.'],
];

$currentMessage = $messageMap[$msg] ?? null;
$adminInitials = initials_from_name($_SESSION['nom'] ?? 'Admin', 'AD');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Validation Médecins | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --navy: #0b3b5f;
            --mint: #2dd4bf;
            --orange: #f59e0b;
            --red: #dc2626;
            --glass-bg: rgba(255,255,255,0.72);
            --glass-border: rgba(255,255,255,0.72);
            --shadow: 0 22px 60px rgba(11, 59, 95, 0.12);
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(45,212,191,0.22), transparent 34%),
                radial-gradient(circle at bottom right, rgba(245,158,11,0.12), transparent 30%),
                linear-gradient(135deg, #f8fcff 0%, #eef9f7 52%, #f7fbff 100%);
            overflow-x: hidden;
        }

        .brand-text { color: var(--navy); }

        .page-shell {
            margin-left: 300px;
            padding: 110px 28px 44px;
        }

        .top-header {
            position: fixed;
            top: 20px;
            left: 320px;
            right: 24px;
            z-index: 12;
            min-height: 74px;
            border-radius: 26px;
            padding: 0 1.4rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .glass-card,
        .glass-panel {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            box-shadow: var(--shadow);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
            border-radius: 26px;
        }

        .stats-card {
            transition: transform .22s ease, box-shadow .22s ease;
        }
        .stats-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 28px 78px rgba(11,59,95,.16);
        }

        .doctor-card {
            background: rgba(255,255,255,.64);
            border: 1px solid rgba(255,255,255,.78);
            border-radius: 24px;
            transition: transform .22s ease, background .22s ease;
        }
        .doctor-card:hover {
            transform: translateY(-3px);
            background: rgba(255,255,255,.84);
        }

        .doctor-avatar {
            width: 58px;
            height: 58px;
            border-radius: 19px;
            background: linear-gradient(135deg, var(--navy), var(--mint));
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            letter-spacing: .04em;
            flex: 0 0 auto;
        }

        .document-preview {
            width: 100%;
            max-height: 260px;
            object-fit: cover;
            border-radius: 18px;
            border: 1px solid rgba(11,59,95,.10);
            background: white;
        }

        .pdf-card {
            border: 1px dashed rgba(11,59,95,.22);
            background: rgba(255,255,255,.58);
            border-radius: 18px;
            padding: 1.2rem;
        }

        .filter-pill {
            border-radius: 999px;
            padding: .6rem 1rem;
            font-weight: 700;
            text-decoration: none;
            border: 1px solid rgba(11,59,95,.12);
            background: rgba(255,255,255,.55);
            color: var(--navy);
            display: inline-flex;
            align-items: center;
            gap: .45rem;
        }
        .filter-pill.active {
            background: linear-gradient(135deg, var(--navy), var(--mint));
            color: white;
            border-color: transparent;
            box-shadow: 0 14px 28px rgba(11,94,215,.16);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--navy), var(--mint));
            border: none;
        }

        .sidebar-mini-note {
            margin: 0 1rem 1rem;
            padding: .85rem;
            border-radius: 18px;
            background: rgba(45,212,191,.12);
            color: var(--navy);
            border: 1px solid rgba(45,212,191,.24);
            font-size: .78rem;
        }

        @media (max-width: 991.98px) {
            .page-shell { margin-left: 0; padding: 24px 16px 36px; }
            .top-header { position: static; margin: 16px; }
            .sidebar { position: static !important; width: auto !important; margin: 16px !important; }
        }
    </style>
</head>
<body>
    <div class="sahtek-transition" aria-hidden="true">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>

    <div class="bg-blobs" aria-hidden="true">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="sidebar glass-panel shadow-sm">
        <a href="admin_dashboard.php" class="sidebar-brand fw-bold fs-4 text-decoration-none px-4 mb-4 brand-text d-flex align-items-center gap-2">
            <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
        </a>

        <div class="sidebar-profile">
            <div class="profile-circle" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);color:white;">
                <?= e($adminInitials) ?>
            </div>
            <div>
                <h6 class="mb-0 fw-bold brand-text" style="font-size:.9rem;"><?= e($_SESSION['nom'] ?? 'Admin') ?></h6>
                <small class="text-muted" style="font-size:.75rem;">Admin local</small>
            </div>
        </div>

        <div class="sidebar-mini-note">
            <strong><i class="bi bi-hospital me-1"></i><?= e($hopitalNom) ?></strong><br>
            Validation limitée aux médecins de cet hôpital.
        </div>

        <div class="nav flex-column flex-grow-1">
            <a class="nav-link" href="admin_dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard local</a>
            <a class="nav-link active" href="admin_doctor_verifications.php"><i class="bi bi-patch-check"></i> Validation médecins</a>
        </div>

        <div class="nav flex-column mt-auto px-3">
            <hr class="text-muted opacity-25">
            <a class="nav-link text-danger" href="logout.php"><i class="bi bi-box-arrow-right"></i> Déconnexion</a>
        </div>
    </nav>

    <header class="top-header glass-panel">
        <div>
            <h4 class="mb-0 fw-bold brand-text">Validation des médecins</h4>
            <small class="text-muted">Contrôle des documents professionnels avant activation du compte.</small>
        </div>
        <a href="admin_dashboard.php" class="btn btn-outline-primary rounded-pill px-4">
            <i class="bi bi-arrow-left me-1"></i> Retour admin
        </a>
    </header>

    <main class="page-shell">
        <?php if ($currentMessage): ?>
            <div class="alert alert-<?= e($currentMessage[0]) ?> alert-dismissible fade show rounded-4 shadow-sm" role="alert">
                <?= e($currentMessage[1]) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($blockingError): ?>
            <section class="glass-card p-4 p-lg-5">
                <h5 class="fw-bold text-danger mb-2"><i class="bi bi-shield-exclamation me-2"></i>Espace indisponible</h5>
                <p class="text-muted mb-0">La validation des médecins doit être finalisée avant utilisation. Contactez l'administrateur technique.</p>
            </section>
        <?php else: ?>
            <section class="row g-4 mb-4">
                <div class="col-md-3">
                    <div class="glass-card stats-card p-4 text-center h-100">
                        <div class="fs-1 text-warning"><i class="bi bi-hourglass-split"></i></div>
                        <h2 class="fw-bold brand-text mb-0"><?= e($stats['PENDING']) ?></h2>
                        <p class="text-muted mb-0 fw-semibold">En attente</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="glass-card stats-card p-4 text-center h-100">
                        <div class="fs-1 text-success"><i class="bi bi-patch-check-fill"></i></div>
                        <h2 class="fw-bold text-success mb-0"><?= e($stats['APPROVED']) ?></h2>
                        <p class="text-muted mb-0 fw-semibold">Approuvés</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="glass-card stats-card p-4 text-center h-100">
                        <div class="fs-1 text-danger"><i class="bi bi-x-octagon-fill"></i></div>
                        <h2 class="fw-bold text-danger mb-0"><?= e($stats['REJECTED']) ?></h2>
                        <p class="text-muted mb-0 fw-semibold">Refusés</p>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="glass-card stats-card p-4 text-center h-100">
                        <div class="fs-1 text-primary"><i class="bi bi-heart-pulse-fill"></i></div>
                        <h2 class="fw-bold text-primary mb-0"><?= e($stats['TOTAL']) ?></h2>
                        <p class="text-muted mb-0 fw-semibold">Médecins suivis</p>
                    </div>
                </div>
            </section>

            <section class="glass-card p-4 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h5 class="fw-bold brand-text mb-1">File de vérification</h5>
                        <p class="text-muted mb-0">Chaque décision est limitée à <strong><?= e($hopitalNom) ?></strong>.</p>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="filter-pill <?= $filter === 'PENDING' ? 'active' : '' ?>" href="?filter=PENDING"><i class="bi bi-hourglass-split"></i> En attente</a>
                        <a class="filter-pill <?= $filter === 'APPROVED' ? 'active' : '' ?>" href="?filter=APPROVED"><i class="bi bi-check-circle"></i> Approuvés</a>
                        <a class="filter-pill <?= $filter === 'REJECTED' ? 'active' : '' ?>" href="?filter=REJECTED"><i class="bi bi-x-circle"></i> Refusés</a>
                        <a class="filter-pill <?= $filter === 'ALL' ? 'active' : '' ?>" href="?filter=ALL"><i class="bi bi-list-ul"></i> Tous</a>
                    </div>
                </div>
            </section>

            <?php if (empty($doctors)): ?>
                <section class="glass-card p-5 text-center">
                    <div class="fs-1 text-muted mb-3"><i class="bi bi-inbox"></i></div>
                    <h5 class="fw-bold brand-text">Aucun médecin dans ce filtre</h5>
                    <p class="text-muted mb-0">Les nouvelles inscriptions médecin apparaîtront ici après l’upload du document.</p>
                </section>
            <?php else: ?>
                <section class="row g-4">
                    <?php foreach ($doctors as $doctor): ?>
                        <?php
                            $status = normalize_verification_status($doctor['verification_status'] ?? 'PENDING');
                            $badge = status_badge($status);
                            $docPath = trim((string)($doctor['doctor_document_path'] ?? ($doctor['medical_file'] ?? '')));
                            $isActive = !$hasActif || (int)($doctor['actif'] ?? 1) === 1;
                        ?>
                        <div class="col-xl-6">
                            <article class="doctor-card p-4 h-100">
                                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="doctor-avatar"><?= e(initials_from_name($doctor['nom'] ?? 'DR')) ?></div>
                                        <div>
                                            <h5 class="fw-bold brand-text mb-1"><?= e($doctor['nom'] ?? 'Médecin') ?></h5>
                                            <div class="text-muted small"><?= e($doctor['email'] ?? '') ?></div>
                                            <?php if ($hasTelephone && !empty($doctor['telephone'])): ?>
                                                <div class="text-muted small"><i class="bi bi-telephone me-1"></i><?= e($doctor['telephone']) ?></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="text-end">
                                        <span class="badge rounded-pill <?= e($badge['class']) ?> px-3 py-2">
                                            <i class="bi <?= e($badge['icon']) ?> me-1"></i><?= e($badge['label']) ?>
                                        </span>
                                        <div class="mt-2">
                                            <?php if ($isActive): ?>
                                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Compte actif</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle rounded-pill">Compte inactif</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-sm-6">
                                        <div class="bg-white rounded-4 p-3 border h-100">
                                            <small class="text-muted fw-semibold">Spécialité</small>
                                            <div class="fw-bold brand-text"><?= e($doctor['specialite'] ?? 'Non spécifiée') ?></div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="bg-white rounded-4 p-3 border h-100">
                                            <small class="text-muted fw-semibold">Secteur</small>
                                            <div class="fw-bold brand-text"><?= e($doctor['secteur_nom'] ?? 'Non assigné') ?></div>
                                        </div>
                                    </div>
                                </div>

                                <?php if ($docPath !== ''): ?>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <h6 class="fw-bold brand-text mb-0"><i class="bi bi-file-earmark-medical me-1"></i>Document professionnel</h6>
                                            <a class="btn btn-sm btn-outline-primary rounded-pill px-3" href="<?= e($docPath) ?>" target="_blank">
                                                Ouvrir <i class="bi bi-box-arrow-up-right ms-1"></i>
                                            </a>
                                        </div>

                                        <?php if (document_is_image($docPath)): ?>
                                            <a href="<?= e($docPath) ?>" target="_blank">
                                                <img src="<?= e($docPath) ?>" class="document-preview" alt="Document professionnel du médecin">
                                            </a>
                                        <?php elseif (document_is_pdf($docPath)): ?>
                                            <div class="pdf-card d-flex align-items-center gap-3">
                                                <div class="fs-1 text-danger"><i class="bi bi-file-earmark-pdf-fill"></i></div>
                                                <div>
                                                    <div class="fw-bold brand-text">Document PDF</div>
                                                    <small class="text-muted">Cliquez sur “Ouvrir” pour examiner le document.</small>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="pdf-card d-flex align-items-center gap-3">
                                                <div class="fs-1 text-primary"><i class="bi bi-file-earmark-fill"></i></div>
                                                <div>
                                                    <div class="fw-bold brand-text">Document joint</div>
                                                    <small class="text-muted">Format non prévisualisable. Ouvrez-le dans un nouvel onglet.</small>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-warning rounded-4">
                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                        Aucun document n’est enregistré pour ce médecin.
                                    </div>
                                <?php endif; ?>

                                <?php if ($hasRejectionReason && !empty($doctor['rejection_reason'])): ?>
                                    <div class="alert alert-danger rounded-4 small">
                                        <strong>Motif de refus :</strong> <?= e($doctor['rejection_reason']) ?>
                                    </div>
                                <?php endif; ?>

                                <?php if ($hasVerifiedAt && !empty($doctor['verified_at'])): ?>
                                    <div class="text-muted small mb-3">
                                        Dernière décision : <?= e(date('d/m/Y à H:i', strtotime($doctor['verified_at']))) ?>
                                    </div>
                                <?php endif; ?>

                                <div class="d-flex flex-wrap gap-2 justify-content-end">
                                    <?php if ($status !== 'APPROVED'): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Approuver ce médecin et activer son compte ?');">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="verify_doctor">
                                            <input type="hidden" name="decision" value="APPROVED">
                                            <input type="hidden" name="doctor_id" value="<?= e($doctor['id']) ?>">
                                            <button type="submit" class="btn btn-success rounded-pill px-4">
                                                <i class="bi bi-check-circle me-1"></i> Approuver
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <?php if ($status !== 'REJECTED'): ?>
                                        <button type="button" class="btn btn-outline-danger rounded-pill px-4" data-bs-toggle="collapse" data-bs-target="#rejectBox<?= e($doctor['id']) ?>">
                                            <i class="bi bi-x-circle me-1"></i> Refuser
                                        </button>
                                    <?php endif; ?>
                                </div>

                                <?php if ($status !== 'REJECTED'): ?>
                                    <div class="collapse mt-3" id="rejectBox<?= e($doctor['id']) ?>">
                                        <form method="POST" class="bg-white rounded-4 p-3 border">
                                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                            <input type="hidden" name="action" value="verify_doctor">
                                            <input type="hidden" name="decision" value="REJECTED">
                                            <input type="hidden" name="doctor_id" value="<?= e($doctor['id']) ?>">
                                            <label class="form-label fw-semibold">Motif du refus</label>
                                            <textarea name="rejection_reason" class="form-control mb-3" rows="3" placeholder="Exemple : document illisible, information manquante..."></textarea>
                                            <button type="submit" class="btn btn-danger rounded-pill px-4" onclick="return confirm('Refuser ce médecin ?');">
                                                Confirmer le refus
                                            </button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        setTimeout(function () {
            document.querySelectorAll('.alert-dismissible').forEach(function (alertEl) {
                bootstrap.Alert.getOrCreateInstance(alertEl).close();
            });
        }, 5000);
    </script>
</body>
</html>
