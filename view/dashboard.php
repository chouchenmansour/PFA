<?php
session_start();

// view/dashboard.php
// Public/home dashboard. Actualités are read from `annonces` only.
// Hospital emergency alerts stay on patient_dashboard.php.

require_once '../config/database.php';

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

function normalize_role($role): string
{
    $role = strtoupper(trim((string) $role));
    $role = str_replace(['-', ' '], '_', $role);

    if ($role === 'SUPERADMIN') {
        return 'SUPER_ADMIN';
    }

    return $role;
}

function dashboard_for_role($role): string
{
    $role = normalize_role($role);

    switch ($role) {
        case 'SUPER_ADMIN':
            return 'super_admin_dashboard.php';
        case 'ADMIN':
            return 'admin_dashboard.php';
        case 'MEDECIN':
            return 'doctor_dashboard.php';
        case 'SECRETAIRE':
            return 'secretaire_dashboard.php';
        case 'PATIENT':
            return 'patient_dashboard.php';
        default:
            return 'login.php';
    }
}

function actualite_config($type): array
{
    $type = strtoupper(trim((string) $type));

    switch ($type) {
        case 'URGENT':
            return [
                'class' => 'actualite-urgent',
                'icon' => 'bi-exclamation-triangle-fill',
                'label' => 'Urgent'
            ];
        case 'CAMPAGNE':
            return [
                'class' => 'actualite-campagne',
                'icon' => 'bi-megaphone-fill',
                'label' => 'Campagne santé'
            ];
        case 'EQUIPEMENT':
            return [
                'class' => 'actualite-equipement',
                'icon' => 'bi-hospital-fill',
                'label' => 'Équipement'
            ];
        default:
            return [
                'class' => 'actualite-info',
                'icon' => 'bi-info-circle-fill',
                'label' => 'Actualité'
            ];
    }
}

function format_date_fr($value): string
{
    if (empty($value)) {
        return '';
    }

    $timestamp = strtotime((string) $value);
    if (!$timestamp) {
        return '';
    }

    return date('d/m/Y à H:i', $timestamp);
}

function get_patient_hospital_ids(PDO $db, int $patientId): array
{
    if ($patientId <= 0 || !table_exists($db, 'rendez_vous')) {
        return [];
    }

    $ids = [];

    try {
        if (column_exists($db, 'rendez_vous', 'hopital_id')) {
            $stmt = $db->prepare("\n                SELECT DISTINCT hopital_id\n                FROM rendez_vous\n                WHERE patient_id = :patient_id\n                  AND hopital_id IS NOT NULL\n            ");
            $stmt->execute([':patient_id' => $patientId]);
            $ids = array_merge($ids, $stmt->fetchAll(PDO::FETCH_COLUMN));
        }

        if (table_exists($db, 'utilisateurs') && column_exists($db, 'utilisateurs', 'hopital_id')) {
            $stmt = $db->prepare("\n                SELECT DISTINCT m.hopital_id\n                FROM rendez_vous r\n                JOIN utilisateurs m ON m.id = r.medecin_id\n                WHERE r.patient_id = :patient_id\n                  AND m.role = 'MEDECIN'\n                  AND m.hopital_id IS NOT NULL\n            ");
            $stmt->execute([':patient_id' => $patientId]);
            $ids = array_merge($ids, $stmt->fetchAll(PDO::FETCH_COLUMN));
        }
    } catch (PDOException $e) {
        return [];
    }

    $ids = array_filter(array_map('intval', $ids), function ($id) {
        return $id > 0;
    });

    return array_values(array_unique($ids));
}

$role = normalize_role($_SESSION['role'] ?? '');
$userId = (int) ($_SESSION['id'] ?? 0);
$userName = $_SESSION['nom'] ?? '';
$my_space_link = isset($_SESSION['role']) ? dashboard_for_role($_SESSION['role']) : 'login.php';

// 1. Platform statistics.
$stats = [
    'total' => 0,
    'medecins' => 0,
    'patients' => 0,
    'hopitaux' => 0
];

try {
    if (table_exists($db, 'utilisateurs')) {
        $stmt_stats = $db->query("SELECT role, COUNT(*) AS count FROM utilisateurs GROUP BY role");
        while ($row = $stmt_stats->fetch(PDO::FETCH_ASSOC)) {
            $count = (int) $row['count'];
            $stats['total'] += $count;

            if (strtoupper($row['role']) === 'MEDECIN') {
                $stats['medecins'] = $count;
            }

            if (strtoupper($row['role']) === 'PATIENT') {
                $stats['patients'] = $count;
            }
        }
    }

    if (table_exists($db, 'hopital')) {
        $stats['hopitaux'] = (int) $db->query("SELECT COUNT(*) FROM hopital")->fetchColumn();
    }
} catch (Throwable $e) {
    // Keep homepage usable even if some tables are not ready.
}

// 2. Actualités from annonces only.
$actualites = [];
$patientHospitalIds = ($role === 'PATIENT') ? get_patient_hospital_ids($db, $userId) : [];

try {
    if (table_exists($db, 'annonces')) {
        $hasActive = column_exists($db, 'annonces', 'active');
        $hasAudience = column_exists($db, 'annonces', 'audience');
        $hasHopitalId = column_exists($db, 'annonces', 'hopital_id');
        $hasDateCreation = column_exists($db, 'annonces', 'date_creation');
        $hasCreatedAt = column_exists($db, 'annonces', 'created_at');
        $hasType = column_exists($db, 'annonces', 'type');
        $hasHopitalTable = table_exists($db, 'hopital');

        $dateColumn = $hasDateCreation ? 'date_creation' : ($hasCreatedAt ? 'created_at' : 'id');
        $conditions = [];
        $params = [];

        if ($hasActive) {
            $conditions[] = "a.active = 1";
        }

        if ($hasAudience) {
            if ($role === 'PATIENT') {
                $conditions[] = "a.audience IN ('TOUS', 'PATIENT')";
            } else {
                $conditions[] = "a.audience = 'TOUS'";
            }
        }

        // For logged-in patients: show hospital actualités only for hospitals where they have appointments.
        // Global/public annonces with hopital_id NULL are also allowed on this public dashboard.
        if ($hasHopitalId) {
            if ($role === 'PATIENT') {
                if (!empty($patientHospitalIds)) {
                    $placeholders = implode(',', array_fill(0, count($patientHospitalIds), '?'));
                    $conditions[] = "(a.hopital_id IS NULL OR a.hopital_id IN ($placeholders))";
                    foreach ($patientHospitalIds as $hid) {
                        $params[] = $hid;
                    }
                } else {
                    $conditions[] = "a.hopital_id IS NULL";
                }
            } else {
                $conditions[] = "a.hopital_id IS NULL";
            }
        }

        $whereSql = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $joinSql = ($hasHopitalId && $hasHopitalTable) ? 'LEFT JOIN hopital h ON h.id = a.hopital_id' : '';
        $selectHopital = ($hasHopitalId && $hasHopitalTable) ? ', h.nom AS hopital_nom' : ', NULL AS hopital_nom';
        $typeOrder = $hasType ? "FIELD(a.type, 'URGENT', 'CAMPAGNE', 'EQUIPEMENT', 'ANNONCE') ASC," : '';

        $stmt_actualites = $db->prepare("\n            SELECT a.* $selectHopital\n            FROM annonces a\n            $joinSql\n            $whereSql\n            ORDER BY $typeOrder a.`$dateColumn` DESC\n            LIMIT 6\n        ");
        $stmt_actualites->execute($params);
        $actualites = $stmt_actualites->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $actualites = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accueil | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --primary-blue: #2dd4bf;
            --deep-medical: #0b3b5f;
            --fresh-mint: #2dd4bf;
            --warm-accent: #f59e0b;
            --danger-red: #dc2626;
            --glass-bg: rgba(255, 255, 255, 0.68);
            --glass-border: rgba(255, 255, 255, 0.82);
            --soft-shadow: 0 24px 70px rgba(11, 59, 95, 0.12);
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            position: relative;
            background: #eef9f7;
            overflow-x: hidden;
            color: var(--deep-medical);
        }

        .hospital-bg {
            position: fixed;
            inset: 0;
            width: 100vw;
            height: 100vh;
            background: url('https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?q=80&w=2053&auto=format&fit=crop') center/cover no-repeat;
            z-index: -4;
            transform: scale(1.04);
        }

        .hospital-glass-overlay {
            position: fixed;
            inset: 0;
            width: 100vw;
            height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.42), transparent 34%),
                radial-gradient(circle at bottom right, rgba(11, 59, 95, 0.22), transparent 36%),
                linear-gradient(135deg, rgba(255, 255, 255, 0.86) 0%, rgba(236, 253, 245, 0.74) 48%, rgba(240, 247, 255, 0.82) 100%);
            backdrop-filter: blur(11px);
            -webkit-backdrop-filter: blur(11px);
            z-index: -3;
        }

        .bg-blobs {
            position: fixed;
            inset: 0;
            z-index: -2;
            pointer-events: none;
            overflow: hidden;
        }

        @keyframes floatBlob {
            0% { transform: translate(0, 0) scale(1) rotate(0deg); }
            40% { transform: translate(30px, -40px) scale(1.06) rotate(8deg); }
            70% { transform: translate(-24px, 20px) scale(0.96) rotate(-6deg); }
            100% { transform: translate(0, 0) scale(1); }
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(72px);
            opacity: .25;
            animation: floatBlob 14s ease-in-out infinite alternate;
        }

        .blob-1 {
            width: 440px;
            height: 440px;
            background: var(--fresh-mint);
            top: -120px;
            left: -100px;
        }

        .blob-2 {
            width: 380px;
            height: 380px;
            background: var(--warm-accent);
            right: -90px;
            bottom: -100px;
            animation-duration: 18s;
        }

        .blob-3 {
            width: 320px;
            height: 320px;
            background: var(--deep-medical);
            top: 42%;
            left: 48%;
            opacity: .10;
            animation-duration: 20s;
        }

        .glass-panel,
        .glass-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            box-shadow: var(--soft-shadow);
        }

        .glass-card {
            border-radius: 28px;
            transition: transform .26s ease, box-shadow .26s ease, border-color .26s ease;
        }

        .glass-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 30px 80px rgba(11, 59, 95, 0.16);
            border-color: rgba(255, 255, 255, 0.96);
        }

        .navbar.glass-panel {
            border-radius: 0 0 24px 24px;
            background: rgba(255, 255, 255, 0.72);
        }

        .brand-text {
            color: var(--deep-medical);
        }

        .hero-section {
            margin-top: 112px;
        }

        .hero-card {
            position: relative;
            overflow: hidden;
            padding: clamp(2rem, 5vw, 4.25rem);
            background: linear-gradient(135deg, rgba(255,255,255,.82), rgba(204,251,241,.52));
        }

        .hero-card::after {
            content: '';
            position: absolute;
            width: 360px;
            height: 360px;
            top: -160px;
            right: -110px;
            border-radius: 50%;
            background: rgba(45, 212, 191, 0.20);
            pointer-events: none;
        }

        .hero-card > * {
            position: relative;
            z-index: 1;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .62rem .95rem;
            border-radius: 999px;
            background: rgba(255,255,255,.72);
            border: 1px solid rgba(255,255,255,.9);
            color: var(--deep-medical);
            font-weight: 700;
            font-size: .84rem;
        }

        .hero-title {
            font-size: clamp(2.5rem, 6vw, 5rem);
            line-height: .95;
            letter-spacing: -0.05em;
        }

        .hero-icon {
            width: 92px;
            height: 92px;
            border-radius: 28px;
            background: rgba(255,255,255,.9);
            color: var(--primary-blue);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            border: 2px solid rgba(11, 59, 95, 0.08);
            box-shadow: 0 18px 42px rgba(11, 59, 95, 0.10);
        }

        .stat-card {
            padding: 1.35rem;
            min-height: 155px;
        }

        .stat-icon {
            width: 54px;
            height: 54px;
            margin: 0 auto .7rem;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            background: rgba(255,255,255,.75);
            border: 1px solid rgba(255,255,255,.9);
        }

        .section-label {
            display: inline-flex;
            align-items: center;
            gap: .5rem;
            padding: .48rem .85rem;
            border-radius: 999px;
            background: rgba(11, 94, 215, .10);
            color: var(--primary-blue);
            border: 1px solid rgba(11, 94, 215, .12);
            font-size: .82rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: .05em;
        }

        .actualite-card {
            position: relative;
            overflow: hidden;
            padding: 1.35rem;
            border-radius: 26px;
            border-left: 6px solid var(--fresh-mint);
            background: rgba(255,255,255,.70);
        }

        .actualite-card::after {
            content: '';
            position: absolute;
            width: 160px;
            height: 160px;
            right: -70px;
            top: -70px;
            border-radius: 50%;
            background: currentColor;
            opacity: .06;
        }

        .actualite-card.actualite-urgent {
            border-left-color: var(--danger-red);
            color: var(--danger-red);
        }

        .actualite-card.actualite-campagne {
            border-left-color: var(--fresh-mint);
            color: #0d9488;
        }

        .actualite-card.actualite-equipement {
            border-left-color: var(--warm-accent);
            color: #b45309;
        }

        .actualite-card.actualite-info {
            border-left-color: var(--primary-blue);
            color: var(--primary-blue);
        }

        .actualite-icon {
            width: 52px;
            height: 52px;
            border-radius: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,.82);
            box-shadow: 0 12px 26px rgba(11, 59, 95, 0.08);
            flex: 0 0 auto;
        }

        .actualite-body {
            color: var(--deep-medical);
        }

        .empty-news {
            padding: 3rem 2rem;
            text-align: center;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--deep-medical), var(--fresh-mint));
            border: none;
            box-shadow: 0 14px 30px rgba(11, 94, 215, .18);
        }

        .btn-primary:hover,
        .btn-outline-primary:hover {
            transform: translateY(-1px);
        }

        .btn-outline-primary {
            background: rgba(255,255,255,.55);
            border-color: rgba(11, 94, 215, .35);
            color: var(--primary-blue);
        }

        .animate-slide-up {
            opacity: 0;
            transform: translateY(18px);
            animation: slideUp .62s cubic-bezier(.16,1,.3,1) forwards;
        }

        @keyframes slideUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 768px) {
            .hero-section {
                margin-top: 92px;
            }

            .navbar .container {
                gap: .75rem;
            }

            .navbar-actions {
                width: 100%;
                justify-content: center;
                flex-wrap: wrap;
            }
        }
    </style>
</head>
<body>
    <div class="hospital-bg"></div>
    <div class="hospital-glass-overlay"></div>

    <div class="sahtek-transition" aria-hidden="true">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>

    <div class="bg-blobs" aria-hidden="true">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="navbar navbar-expand-lg glass-panel fixed-top px-3 py-3">
        <div class="container d-flex justify-content-between align-items-center">
            <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="dashboard.php">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>

            <div class="d-flex align-items-center gap-2 navbar-actions">
                <?php if (isset($_SESSION['id'])): ?>
                    <span class="fw-bold brand-text me-2 d-none d-md-block">
                        <i class="bi bi-person-circle text-primary me-1"></i><?= e($userName) ?>
                    </span>
                    <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="<?= e($my_space_link) ?>">
                        <i class="bi bi-grid-1x2 me-1"></i> Mon Espace
                    </a>
                    <a class="btn btn-outline-danger btn-sm rounded-pill px-4" href="logout.php">
                        <i class="bi bi-box-arrow-right me-1"></i> Déconnexion
                    </a>
                <?php else: ?>
                    <a class="btn btn-outline-primary btn-sm rounded-pill px-4" href="login.php">Connexion</a>
                    <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="register.php">S'inscrire</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <main class="container hero-section pb-5">
        <section class="glass-card hero-card mb-5 animate-slide-up">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <span class="hero-badge mb-4">
                        <i class="bi bi-shield-check text-primary"></i>
                        Plateforme médicale publique tunisienne
                    </span>

                    <h1 class="hero-title fw-bold brand-text mb-3">Bienvenue sur Sahtek</h1>
                    <p class="text-muted fs-5 mb-4" style="max-width: 720px;">
                        Un parcours patient plus clair : triage intelligent, rendez-vous hospitaliers, actualités de vos établissements et suivi médical centralisé.
                    </p>

                    <div class="d-flex flex-wrap gap-3">
                        <a href="<?= isset($_SESSION['id']) ? e($my_space_link) : 'login.php' ?>" class="btn btn-primary rounded-pill px-4 py-2 fw-semibold">
                            <i class="bi bi-grid-1x2 me-1"></i> Accéder à mon espace
                        </a>
                        <a href="search_doctors.php" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-semibold">
                            <i class="bi bi-search me-1"></i> Trouver un médecin
                        </a>
                    </div>
                </div>

                <div class="col-lg-4 d-flex justify-content-lg-end justify-content-center">
                    <div class="hero-icon">
                        <i class="bi bi-heart-pulse"></i>
                    </div>
                </div>
            </div>
        </section>

        <section class="row justify-content-center g-4 mb-5">
            <div class="col-md-3">
                <div class="glass-card stat-card text-center animate-slide-up" style="animation-delay:.08s;">
                    <div class="stat-icon" style="color:var(--primary-blue);"><i class="bi bi-people-fill"></i></div>
                    <h2 class="fw-bold brand-text mb-0" style="font-size:2.45rem;"><?= e($stats['total']) ?></h2>
                    <p class="text-muted mb-0 fw-medium">Utilisateurs inscrits</p>
                </div>
            </div>

            <div class="col-md-3">
                <div class="glass-card stat-card text-center animate-slide-up" style="animation-delay:.14s;">
                    <div class="stat-icon" style="color:var(--fresh-mint);"><i class="bi bi-heart-pulse-fill"></i></div>
                    <h2 class="fw-bold mb-0" style="color:var(--fresh-mint);font-size:2.45rem;"><?= e($stats['medecins']) ?></h2>
                    <p class="text-muted mb-0 fw-medium">Médecins spécialistes</p>
                </div>
            </div>

            <div class="col-md-3">
                <div class="glass-card stat-card text-center animate-slide-up" style="animation-delay:.20s;">
                    <div class="stat-icon" style="color:var(--warm-accent);"><i class="bi bi-person-hearts"></i></div>
                    <h2 class="fw-bold mb-0" style="color:var(--warm-accent);font-size:2.45rem;"><?= e($stats['patients']) ?></h2>
                    <p class="text-muted mb-0 fw-medium">Patients suivis</p>
                </div>
            </div>

            <div class="col-md-3">
                <div class="glass-card stat-card text-center animate-slide-up" style="animation-delay:.26s;">
                    <div class="stat-icon" style="color:var(--deep-medical);"><i class="bi bi-hospital"></i></div>
                    <h2 class="fw-bold brand-text mb-0" style="font-size:2.45rem;"><?= e($stats['hopitaux']) ?></h2>
                    <p class="text-muted mb-0 fw-medium">Hôpitaux connectés</p>
                </div>
            </div>
        </section>

        <section class="mb-4 text-center animate-slide-up" style="animation-delay:.30s;">
            <span class="section-label mb-3">
                <i class="bi bi-newspaper"></i> Actualités
            </span>
            <h2 class="fw-bold brand-text" style="font-size:clamp(2rem,4vw,2.8rem);">Actualités du réseau santé</h2>
            <p class="text-muted fs-5 mb-0">
                Les annonces publiées par les administrateurs locaux des hôpitaux concernés.
            </p>
        </section>

        <section class="row justify-content-center">
            <div class="col-lg-9">
                <?php if (empty($actualites)): ?>
                    <div class="glass-card empty-news animate-slide-up" style="animation-delay:.36s;">
                        <div class="stat-icon mx-auto mb-3" style="width:78px;height:78px;color:var(--fresh-mint);font-size:2rem;">
                            <i class="bi bi-check-circle"></i>
                        </div>
                        <h4 class="fw-bold brand-text">Aucune actualité disponible</h4>
                        <p class="text-muted mb-0">
                            Aucune annonce active n'est actuellement publiée pour votre contexte hospitalier.
                        </p>
                    </div>
                <?php else: ?>
                    <?php foreach ($actualites as $index => $actualite): ?>
                        <?php
                            $type = $actualite['type'] ?? 'ANNONCE';
                            $cfg = actualite_config($type);
                            $dateValue = $actualite['date_creation'] ?? ($actualite['created_at'] ?? null);
                            $dateLabel = format_date_fr($dateValue);
                            $hopitalName = $actualite['hopital_nom'] ?? '';
                            $delay = 0.36 + ($index * 0.08);
                        ?>

                        <article class="glass-card actualite-card <?= e($cfg['class']) ?> mb-4 animate-slide-up" style="animation-delay:<?= e($delay) ?>s;">
                            <div class="d-flex gap-3 align-items-start actualite-body">
                                <div class="actualite-icon">
                                    <i class="bi <?= e($cfg['icon']) ?> fs-3"></i>
                                </div>

                                <div class="w-100">
                                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <span class="badge rounded-pill bg-white text-muted border shadow-sm px-3 py-2">
                                                <?= e($cfg['label']) ?>
                                            </span>
                                            <?php if (!empty($hopitalName)): ?>
                                                <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-2">
                                                    <i class="bi bi-hospital me-1"></i><?= e($hopitalName) ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($dateLabel): ?>
                                            <span class="badge bg-white text-muted border shadow-sm px-3 py-2">
                                                <i class="bi bi-clock me-1"></i><?= e($dateLabel) ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>

                                    <h5 class="fw-bold brand-text mb-2"><?= e($actualite['titre'] ?? 'Actualité') ?></h5>
                                    <p class="text-muted mb-0" style="line-height:1.65;font-size:1.03rem;">
                                        <?= nl2br(e($actualite['message'] ?? '')) ?>
                                    </p>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
</body>
</html>
