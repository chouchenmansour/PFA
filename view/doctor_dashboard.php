<?php
// view/doctor_dashboard.php
session_start();

// EMPÊCHER LA MISE EN CACHE DU NAVIGATEUR
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

date_default_timezone_set('Africa/Tunis');

if (!isset($_SESSION['id']) || !isset($_SESSION['role']) || $_SESSION['role'] !== 'MEDECIN') {
    header('Location: login.php');
    exit();
}

require_once '../config/database.php';
$cnx = $db;

$medecin_id = (int) $_SESSION['id'];
$message = '';
$message_type = 'success';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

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

function column_allows_value(PDO $db, string $table, string $column, string $value): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
        return false;
    }

    try {
        $stmt = $db->query("SHOW COLUMNS FROM `$table` LIKE '$column'");
        $row = $stmt ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

        if (!$row || empty($row['Type'])) {
            return true;
        }

        $type = strtolower((string) $row['Type']);

        if (!str_starts_with($type, 'enum(')) {
            return true;
        }

        return stripos($type, "'" . strtolower($value) . "'") !== false;
    } catch (Throwable $e) {
        return true;
    }
}

function normalize_status($value): string
{
    $value = trim((string) $value);
    $value = strtr($value, [
        'à' => 'a', 'â' => 'a', 'ä' => 'a', 'À' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'ç' => 'c', 'Ç' => 'C',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'î' => 'i', 'ï' => 'i', 'Î' => 'I', 'Ï' => 'I',
        'ô' => 'o', 'ö' => 'o', 'Ô' => 'O', 'Ö' => 'O',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        '-' => '_', ' ' => '_'
    ]);

    $value = strtoupper($value);
    $value = preg_replace('/[^A-Z0-9_]/', '_', $value);
    return preg_replace('/_+/', '_', $value);
}

function initials_from_name($name, string $fallback = 'DR'): string
{
    $name = trim((string) $name);
    if ($name === '') {
        return $fallback;
    }

    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }

    return strtoupper(substr($name, 0, 2));
}

function format_fr_date($dateString): string
{
    if (empty($dateString)) {
        return 'Date non définie';
    }

    $date = new DateTime($dateString);

    $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    $mois = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    return $jours[(int) $date->format('w')] . ' ' . $date->format('d') . ' ' . $mois[(int) $date->format('n')] . ' ' . $date->format('Y');
}

function safe_time($timeString): string
{
    if (empty($timeString)) {
        return '--:--';
    }

    return date('H:i', strtotime($timeString));
}

function appointment_badge_config($statut): array
{
    $normalized = normalize_status($statut);

    return match ($normalized) {
        'VALIDE', 'VALIDEE', 'CONFIRME', 'CONFIRMEE' => [
            'class' => 'bg-success-subtle text-success border border-success-subtle',
            'text' => 'Confirmé',
            'icon' => 'bi-check-circle-fill'
        ],
        'TERMINE', 'TERMINEE' => [
            'class' => 'bg-primary-subtle text-primary border border-primary-subtle',
            'text' => 'Terminé',
            'icon' => 'bi-clipboard-check-fill'
        ],
        'EN_ATTENTE', 'PENDING' => [
            'class' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
            'text' => 'En attente',
            'icon' => 'bi-hourglass-split'
        ],
        'ANNULE', 'ANNULEE', 'REFUSE', 'REFUSEE' => [
            'class' => 'bg-danger-subtle text-danger border border-danger-subtle',
            'text' => 'Annulé',
            'icon' => 'bi-x-circle-fill'
        ],
        default => [
            'class' => 'bg-secondary-subtle text-secondary border border-secondary-subtle',
            'text' => $statut ?: 'Non défini',
            'icon' => 'bi-circle-fill'
        ]
    };
}

function count_value(PDO $db, string $sql, array $params = []): int
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

$hasUserActif = column_exists($cnx, 'utilisateurs', 'actif');
$hasUserVerification = column_exists($cnx, 'utilisateurs', 'verification_status');
$hasUserHopital = column_exists($cnx, 'utilisateurs', 'hopital_id');
$hasUserSecteur = column_exists($cnx, 'utilisateurs', 'secteur_id');
$hasUserTelephone = column_exists($cnx, 'utilisateurs', 'telephone');

$hasRdvHeureFin = column_exists($cnx, 'rendez_vous', 'heure_fin');
$hasRdvCompletedAt = column_exists($cnx, 'rendez_vous', 'completed_at');
$hasRdvCompletedBy = column_exists($cnx, 'rendez_vous', 'completed_by');
$hasRdvHiddenForDoctor = column_exists($cnx, 'rendez_vous', 'hidden_for_doctor');
$hasRdvHopital = column_exists($cnx, 'rendez_vous', 'hopital_id');
$hasRdvSecteur = column_exists($cnx, 'rendez_vous', 'secteur_id');
$canSetTermineStatus = column_allows_value($cnx, 'rendez_vous', 'statut', 'TERMINE');

$doctorColumns = ['id', 'nom', 'email', 'specialite', 'role'];
if ($hasUserActif) $doctorColumns[] = 'actif';
if ($hasUserVerification) $doctorColumns[] = 'verification_status';
if ($hasUserHopital) $doctorColumns[] = 'hopital_id';
if ($hasUserSecteur) $doctorColumns[] = 'secteur_id';

$doctorSelect = '`' . implode('`, `', $doctorColumns) . '`';
$stmt_info = $cnx->prepare("SELECT $doctorSelect FROM utilisateurs WHERE id = :id AND role = 'MEDECIN' LIMIT 1");
$stmt_info->execute([':id' => $medecin_id]);
$info = $stmt_info->fetch(PDO::FETCH_ASSOC);

if (!$info) {
    header('Location: login.php');
    exit();
}

$doctorAccessError = '';
if ($hasUserActif && (int) ($info['actif'] ?? 1) !== 1) {
    $doctorAccessError = "Votre compte médecin est désactivé. Contactez l'admin local.";
}

if (!$doctorAccessError && $hasUserVerification) {
    $verificationStatus = strtoupper(trim((string) ($info['verification_status'] ?? '')));

    if ($verificationStatus === 'PENDING') {
        $doctorAccessError = "Votre compte médecin est en attente de validation par l'admin local.";
    } elseif ($verificationStatus === 'REJECTED') {
        $doctorAccessError = "Votre compte médecin a été refusé. Contactez l'administration.";
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$doctorAccessError) {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $postedToken)) {
        $message = "Session expirée. Rechargez la page puis réessayez.";
        $message_type = 'danger';
    } else {
        $action = $_POST['action'] ?? '';

        if ($action === 'terminer_rdv') {
            $rdv_id = (int) ($_POST['rdv_id'] ?? 0);

            if ($rdv_id <= 0) {
                $message = "Rendez-vous invalide.";
                $message_type = 'danger';
            } else {
                $sets = [];
                $params = [
                    ':rdv_id' => $rdv_id,
                    ':medecin_id' => $medecin_id
                ];

                if ($canSetTermineStatus) {
                    $sets[] = "statut = 'TERMINE'";
                }
                if ($hasRdvCompletedAt) {
                    $sets[] = "completed_at = NOW()";
                }
                if ($hasRdvCompletedBy) {
                    $sets[] = "completed_by = :completed_by";
                    $params[':completed_by'] = $medecin_id;
                }
                if ($hasRdvHiddenForDoctor) {
                    $sets[] = "hidden_for_doctor = 1";
                }

                if (empty($sets)) {
                    $message = "La clôture des consultations n'est pas encore disponible.";
                    $message_type = 'warning';
                } else {
                    try {
                        $stmtFinish = $cnx->prepare("
                            UPDATE rendez_vous
                            SET " . implode(', ', $sets) . "
                            WHERE id = :rdv_id
                              AND medecin_id = :medecin_id
                              AND UPPER(statut) IN ('VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE')
                        ");
                        $stmtFinish->execute($params);

                        if ($stmtFinish->rowCount() > 0) {
                            $message = "Rendez-vous marqué comme terminé et retiré de votre planning actif.";
                            $message_type = 'success';
                        } else {
                            $message = "Action refusée : rendez-vous introuvable, déjà traité ou non confirmé.";
                            $message_type = 'warning';
                        }
                    } catch (PDOException $e) {
                        $message = "Erreur lors de la clôture du rendez-vous.";
                        $message_type = 'danger';
                    }
                }
            }
        }
    }
}

$hiddenCondition = $hasRdvHiddenForDoctor ? "AND COALESCE(r.hidden_for_doctor, 0) = 0" : "";
$completedCondition = $hasRdvCompletedAt ? "AND r.completed_at IS NULL" : "";

$selectFields = [
    'r.id',
    'r.date',
    'r.heure_debut',
    'r.statut',
    'r.emergency_case',
    'p.nom AS patient_nom'
];
$selectFields[] = $hasRdvHeureFin ? 'r.heure_fin' : 'NULL AS heure_fin';
$selectFields[] = $hasUserTelephone ? 'p.telephone AS patient_tel' : 'NULL AS patient_tel';

$planning_jour = [];
if (!$doctorAccessError) {
    try {
        $stmt_rdv = $cnx->prepare("
            SELECT " . implode(', ', $selectFields) . "
            FROM rendez_vous r
            JOIN utilisateurs p ON r.patient_id = p.id
            WHERE r.medecin_id = :mid
              AND r.date = CURDATE()
              AND UPPER(r.statut) IN ('VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE')
              $hiddenCondition
              $completedCondition
            ORDER BY r.heure_debut ASC, r.id ASC
        ");
        $stmt_rdv->execute([':mid' => $medecin_id]);
        $planning_jour = $stmt_rdv->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $planning_jour = [];
        $message = "Erreur lors du chargement du planning.";
        $message_type = 'danger';
    }
}

$statusConfirmedSql = "UPPER(statut) IN ('VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE')";
$hiddenStatsCondition = $hasRdvHiddenForDoctor ? "AND COALESCE(hidden_for_doctor, 0) = 0" : "";
$completedStatsCondition = $hasRdvCompletedAt ? "AND completed_at IS NULL" : "";

$stats = [
    'patients_total' => count_value($cnx, "SELECT COUNT(DISTINCT patient_id) FROM rendez_vous WHERE medecin_id = :mid", [':mid' => $medecin_id]),
    'rdv_aujourdhui' => count($planning_jour),
    'urgences' => count_value($cnx, "
        SELECT COUNT(*)
        FROM rendez_vous
        WHERE medecin_id = :mid
          AND date = CURDATE()
          AND $statusConfirmedSql
          AND emergency_case = 1
          $hiddenStatsCondition
          $completedStatsCondition
    ", [':mid' => $medecin_id]),
    'termines' => 0,
    'prochain_passage' => '—'
];

if (!empty($planning_jour)) {
    $stats['prochain_passage'] = safe_time($planning_jour[0]['heure_debut'] ?? null);
}

if ($hasRdvCompletedAt) {
    $stats['termines'] = count_value($cnx, "
        SELECT COUNT(*)
        FROM rendez_vous
        WHERE medecin_id = :mid
          AND DATE(completed_at) = CURDATE()
    ", [':mid' => $medecin_id]);
} else {
    $stats['termines'] = count_value($cnx, "
        SELECT COUNT(*)
        FROM rendez_vous
        WHERE medecin_id = :mid
          AND date = CURDATE()
          AND UPPER(statut) IN ('TERMINE', 'TERMINEE', 'TERMINÉ', 'TERMINÉE')
    ", [':mid' => $medecin_id]);
}

$doctorName = $info['nom'] ?? 'Docteur';
$doctorInitials = initials_from_name($doctorName);
$todayLabel = format_fr_date(date('Y-m-d'));
$verificationLabel = $hasUserVerification && !empty($info['verification_status']) ? $info['verification_status'] : 'APPROVED';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Planning du Jour | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --doctor-primary: #0b3b5f;
            --doctor-mint: #2dd4bf;
            --doctor-warm: #f59e0b;
            --doctor-red: #dc2626;
            --doctor-muted: #64748b;
            --doctor-glass: rgba(255, 255, 255, 0.72);
            --doctor-border: rgba(255, 255, 255, 0.56);
            --doctor-shadow: 0 24px 70px rgba(11, 59, 95, 0.13);
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.22), transparent 33%),
                radial-gradient(circle at bottom right, rgba(245, 158, 11, 0.13), transparent 30%),
                linear-gradient(135deg, #f8fcff 0%, #eef9f7 52%, #f7fbff 100%);
            overflow-x: hidden;
        }

        .bg-blobs {
            position: fixed;
            inset: 0;
            z-index: 0;
            pointer-events: none;
            overflow: hidden;
        }

        @keyframes floatBlob {
            0% { transform: translate(0, 0) scale(1); }
            33% { transform: translate(30px, -40px) scale(1.05); }
            66% { transform: translate(-20px, 20px) scale(0.95); }
            100% { transform: translate(0, 0) scale(1); }
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: 0.22;
            animation: floatBlob 12s ease-in-out infinite alternate;
        }

        .blob-1 { width: 500px; height: 500px; background: var(--doctor-mint); top: -150px; left: -100px; }
        .blob-2 { width: 400px; height: 400px; background: var(--doctor-warm); bottom: -100px; right: -100px; animation-duration: 16s; }
        .blob-3 { width: 300px; height: 300px; background: var(--doctor-primary); top: 50%; left: 40%; opacity: 0.08; }

        .glass-card,
        .glass-panel {
            background: var(--doctor-glass);
            border: 1px solid var(--doctor-border);
            box-shadow: var(--doctor-shadow);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
        }

        .glass-card {
            border-radius: 28px;
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }

        .glass-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 30px 82px rgba(11, 59, 95, 0.17);
            border-color: rgba(255, 255, 255, 0.74);
        }

        .brand-text { color: var(--doctor-primary); }

        .dashboard-header {
            left: 20px;
            right: 20px;
            height: 76px;
            border-radius: 26px;
            padding: 0 1.5rem;
        }

        .main-content {
            margin-left: 0;
            padding: 116px 20px 42px;
            position: relative;
            z-index: 2;
        }

        .readonly-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 0.85rem;
            border-radius: 999px;
            color: #0f766e;
            background: rgba(45, 212, 191, 0.14);
            border: 1px solid rgba(45, 212, 191, 0.24);
            font-weight: 700;
            font-size: 0.8rem;
        }

        .sidebar-readonly-note {
            margin: 0 1rem 1rem;
            padding: 0.9rem;
            border-radius: 18px;
            background: rgba(45, 212, 191, 0.12);
            color: var(--doctor-primary);
            border: 1px solid rgba(45, 212, 191, 0.22);
            font-size: 0.78rem;
            line-height: 1.35;
        }

        .stat-icon {
            width: 72px;
            height: 72px;
            border-radius: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            flex: 0 0 auto;
        }

        .planning-card { overflow: hidden; }

        .planning-table {
            border-collapse: separate;
            border-spacing: 0 0.75rem;
        }

        .planning-table tbody tr {
            background: rgba(255, 255, 255, 0.62);
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .planning-table tbody tr:hover {
            transform: translateX(4px);
            background: rgba(255, 255, 255, 0.82);
        }

        .planning-table tbody td {
            padding: 1rem;
            border: 0;
            vertical-align: middle;
        }

        .planning-table tbody td:first-child { border-radius: 18px 0 0 18px; }
        .planning-table tbody td:last-child { border-radius: 0 18px 18px 0; }

        .patient-avatar {
            width: 48px;
            height: 48px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--doctor-primary);
            background: rgba(255, 255, 255, 0.92);
            border: 1px solid rgba(11, 59, 95, 0.08);
            box-shadow: 0 10px 24px rgba(11, 59, 95, 0.08);
            font-weight: 800;
            letter-spacing: 0.04em;
        }

        .time-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.55rem 0.75rem;
            border-radius: 14px;
            color: var(--doctor-primary);
            background: rgba(45, 212, 191, 0.14);
            border: 1px solid rgba(45, 212, 191, 0.18);
            font-weight: 800;
        }

        .empty-state {
            border: 1px dashed rgba(11, 59, 95, 0.20);
            background: rgba(255, 255, 255, 0.54);
            border-radius: 24px;
            padding: 2.2rem;
        }

        .finish-btn {
            border-radius: 999px;
            font-weight: 700;
            border: none;
            background: linear-gradient(135deg, var(--doctor-primary), var(--doctor-mint));
            color: #fff;
            padding: 0.55rem 0.95rem;
            box-shadow: 0 12px 24px rgba(11, 59, 95, 0.14);
            transition: transform 0.2s ease, filter 0.2s ease;
        }

        .finish-btn:hover {
            transform: translateY(-1px);
            filter: brightness(1.03);
        }

        .blocked-card {
            border-left: 5px solid var(--doctor-warm);
            background: rgba(255, 255, 255, 0.78);
        }

        .animate-slide-up {
            opacity: 0;
            transform: translateY(16px);
            animation: slideUp 0.55s ease forwards;
        }

        @keyframes slideUp {
            to { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 991.98px) {
            .planning-table thead { display: none; }
            .planning-table,
            .planning-table tbody,
            .planning-table tr,
            .planning-table td {
                display: block;
                width: 100%;
            }
            .planning-table tbody tr {
                border-radius: 20px;
                padding: 0.4rem 0;
            }
            .planning-table tbody td:first-child,
            .planning-table tbody td:last-child {
                border-radius: 0;
            }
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

    <header class="dashboard-header glass-panel shadow-sm">
        <div class="d-flex align-items-center gap-3">
            <a href="dashboard.php" class="fw-bold brand-text text-decoration-none d-flex align-items-center gap-2">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>
            <div class="vr opacity-25 d-none d-md-block"></div>
            <div>
                <h4 class="mb-0 fw-bold brand-text">Planning du Jour</h4>
                <small class="text-muted">Consultations confirmées par le secrétariat</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="fw-semibold text-muted d-none d-md-inline"><?= e($info['specialite'] ?? 'Médecin') ?></span>
            <a class="btn btn-outline-danger btn-sm rounded-pill px-3" href="logout.php">
                <i class="bi bi-box-arrow-right me-1"></i> Déconnexion
            </a>
        </div>
    </header>

    <main class="main-content">
        <?php if ($message): ?>
            <div class="alert alert-<?= e($message_type) ?> alert-dismissible fade show shadow-sm rounded-4 animate-slide-up" role="alert">
                <?= e($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
            </div>
        <?php endif; ?>

        <?php if ($doctorAccessError): ?>
            <section class="glass-card blocked-card p-4 p-lg-5 animate-slide-up">
                <span class="readonly-pill mb-3" style="color:#92400e;background:rgba(245,158,11,0.16);border-color:rgba(245,158,11,0.32);">
                    <i class="bi bi-shield-exclamation"></i> Accès médecin suspendu
                </span>

                <h2 class="fw-bold brand-text mb-2">Compte non opérationnel</h2>
                <p class="text-muted fs-5 mb-0"><?= e($doctorAccessError) ?></p>
            </section>
        <?php else: ?>
            <section class="glass-card p-4 p-lg-5 mb-4 animate-slide-up" style="animation-delay: 0.05s; background: linear-gradient(135deg, rgba(255,255,255,0.86), rgba(204,251,241,0.42));">
                <div class="row align-items-center g-4">
                    <div class="col-lg-8">
                        <span class="readonly-pill mb-3">
                            <i class="bi bi-shield-check-fill"></i> Statut <?= e($verificationLabel) ?>
                        </span>

                        <h1 class="fw-bold brand-text mb-2" style="font-size: clamp(2rem, 4vw, 3.15rem);">
                            Bonjour, <?= e($doctorName) ?>
                        </h1>

                        <p class="text-muted fs-5 mb-0">
                            Voici votre planning du <?= e($todayLabel) ?>. Les créneaux, disponibilités et validations sont assignés par le secrétariat.
                        </p>
                    </div>

                    <div class="col-lg-4">
                        <div class="glass-card p-3 shadow-sm" style="background: rgba(255,255,255,0.56);">
                            <div class="d-flex align-items-center gap-3">
                                <div class="stat-icon" style="width: 62px; height: 62px; background: rgba(45,212,191,0.18); color: #0f766e;">
                                    <i class="bi bi-clock-history"></i>
                                </div>

                                <div>
                                    <small class="text-muted fw-semibold">Prochain passage</small>
                                    <div class="fw-bold fs-3 brand-text"><?= e($stats['prochain_passage']) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="row g-4 mb-4">
                <div class="col-md-3">
                    <div class="glass-card p-4 d-flex align-items-center gap-3 h-100 animate-slide-up" style="animation-delay: 0.1s;">
                        <div class="stat-icon" style="background: rgba(45,212,191,0.15); color: #0f766e;"><i class="bi bi-calendar2-check-fill"></i></div>
                        <div>
                            <h2 class="fw-bold brand-text mb-0" style="font-size: 2.2rem;"><?= e($stats['rdv_aujourdhui']) ?></h2>
                            <p class="text-muted mb-0 fw-medium">RDV aujourd'hui</p>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="glass-card p-4 d-flex align-items-center gap-3 h-100 animate-slide-up" style="animation-delay: 0.16s;">
                        <div class="stat-icon" style="background: rgba(11, 59, 95, 0.10); color: var(--doctor-primary);"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <h2 class="fw-bold brand-text mb-0" style="font-size: 2.2rem;"><?= e($stats['patients_total']) ?></h2>
                            <p class="text-muted mb-0 fw-medium">Patients uniques</p>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="glass-card p-4 d-flex align-items-center gap-3 h-100 animate-slide-up" style="animation-delay: 0.22s;">
                        <div class="stat-icon" style="background: rgba(245, 158, 11, 0.15); color: #d97706;"><i class="bi bi-exclamation-triangle-fill"></i></div>
                        <div>
                            <h2 class="fw-bold brand-text mb-0" style="font-size: 2.2rem;"><?= e($stats['urgences']) ?></h2>
                            <p class="text-muted mb-0 fw-medium">Urgences</p>
                        </div>
                    </div>
                </div>

                <div class="col-md-3">
                    <div class="glass-card p-4 d-flex align-items-center gap-3 h-100 animate-slide-up" style="animation-delay: 0.28s;">
                        <div class="stat-icon" style="background: rgba(45,212,191,0.14); color: #0f766e;"><i class="bi bi-clipboard-check-fill"></i></div>
                        <div>
                            <h2 class="fw-bold brand-text mb-0" style="font-size: 2.2rem;"><?= e($stats['termines']) ?></h2>
                            <p class="text-muted mb-0 fw-medium">Terminés</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="glass-card planning-card p-4 p-lg-5 mb-5 animate-slide-up" style="animation-delay: 0.34s;">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                    <div>
                        <span class="readonly-pill mb-2"><i class="bi bi-eye-fill"></i> Aucun contrôle de disponibilité</span>
                        <h5 class="fw-bold brand-text mb-0">Planning confirmé</h5>
                        <small class="text-muted">Les lignes terminées sont clôturées et retirées de votre planning actif sans supprimer l'historique.</small>
                    </div>

                    <span class="badge bg-white text-muted border px-3 py-2 rounded-pill shadow-sm">
                        <i class="bi bi-shield-check me-1 text-success"></i> Géré par le secrétariat
                    </span>
                </div>

                <?php if (count($planning_jour) > 0): ?>
                    <div class="table-responsive">
                        <table class="table planning-table align-middle mb-0">
                            <thead>
                                <tr class="text-muted small text-uppercase" style="letter-spacing: 0.06em;">
                                    <th>Heure</th>
                                    <th>Patient</th>
                                    <th>Référence</th>
                                    <th>Statut</th>
                                    <th class="text-end">Clôture</th>
                                </tr>
                            </thead>

                            <tbody>
                                <?php foreach ($planning_jour as $rdv): ?>
                                    <?php
                                        $badge = appointment_badge_config($rdv['statut'] ?? '');
                                        $patientName = $rdv['patient_nom'] ?? 'Patient';
                                        $patientInitials = initials_from_name($patientName, 'PA');
                                        $heureDebut = safe_time($rdv['heure_debut'] ?? null);
                                        $heureFin = !empty($rdv['heure_fin']) ? safe_time($rdv['heure_fin']) : null;
                                        $timeLabel = $heureFin ? $heureDebut . ' - ' . $heureFin : $heureDebut;
                                    ?>

                                    <tr>
                                        <td style="width: 190px;">
                                            <span class="time-chip"><i class="bi bi-clock"></i><?= e($timeLabel) ?></span>
                                        </td>

                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="patient-avatar"><?= e($patientInitials) ?></div>
                                                <div>
                                                    <h6 class="mb-0 fw-bold brand-text"><?= e($patientName) ?></h6>
                                                    <small class="text-muted">
                                                        <?= !empty($rdv['patient_tel']) ? e($rdv['patient_tel']) : 'Consultation assignée par le secrétariat' ?>
                                                    </small>
                                                    <?php if (!empty($rdv['emergency_case'])): ?>
                                                        <span class="badge bg-danger ms-2 rounded-pill" style="font-size: 0.68rem;">URGENCE</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>

                                        <td>
                                            <span class="text-muted fw-semibold">RDV #<?= e($rdv['id']) ?></span>
                                        </td>

                                        <td>
                                            <span class="badge rounded-pill px-3 py-2 fw-semibold <?= e($badge['class']) ?>">
                                                <i class="bi <?= e($badge['icon']) ?> me-1"></i><?= e($badge['text']) ?>
                                            </span>
                                        </td>

                                        <td class="text-end">
                                            <form method="POST" onsubmit="return confirm('Marquer ce rendez-vous comme terminé ? Il sera retiré de votre planning actif.');">
                                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                <input type="hidden" name="action" value="terminer_rdv">
                                                <input type="hidden" name="rdv_id" value="<?= e($rdv['id']) ?>">
                                                <button type="submit" class="finish-btn">
                                                    <i class="bi bi-check2-circle me-1"></i> Terminer
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state text-center">
                        <div class="stat-icon mx-auto mb-3" style="background: rgba(11, 59, 95, 0.08); color: var(--doctor-primary);">
                            <i class="bi bi-calendar2-x"></i>
                        </div>

                        <h5 class="fw-bold brand-text mb-2">Aucun rendez-vous confirmé aujourd'hui</h5>
                        <p class="text-muted mb-0">Votre planning actif est vide. Les rendez-vous apparaissent ici uniquement après validation par le secrétariat.</p>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        setTimeout(function () {
            const alert = document.querySelector('.alert');
            if (alert && window.bootstrap) {
                bootstrap.Alert.getOrCreateInstance(alert).close();
            }
        }, 4500);
    </script>
</body>
</html>
