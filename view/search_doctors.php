<?php
session_start();

// EMPÊCHER LA MISE EN CACHE (Correction BFCache)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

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

    return $role === 'SUPERADMIN' ? 'SUPER_ADMIN' : $role;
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

function initials_from_name($name): string
{
    $name = trim((string) $name);
    if ($name === '') {
        return 'DR';
    }

    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }

    return strtoupper(substr($name, 0, 2));
}

function doctor_status_badge($status): array
{
    $status = strtoupper(trim((string) $status));

    if ($status === 'URGENCE' || $status === 'EN_URGENCE') {
        return [
            'label' => 'En urgence',
            'class' => 'status-warning',
            'icon' => 'bi-exclamation-triangle-fill'
        ];
    }

    if ($status === 'INDISPONIBLE') {
        return [
            'label' => 'Indisponible',
            'class' => 'status-muted',
            'icon' => 'bi-slash-circle'
        ];
    }

    return [
        'label' => 'Disponible',
        'class' => 'status-ok',
        'icon' => 'bi-check-circle-fill'
    ];
}

function format_slot($slot): string
{
    if (empty($slot)) {
        return 'Aucun créneau publié';
    }

    $timestamp = strtotime((string) $slot);
    if (!$timestamp) {
        return 'Créneau à vérifier';
    }

    return date('d/m/Y', $timestamp) . ' à ' . date('H:i', $timestamp);
}

$is_logged_in = isset($_SESSION['id']);
$user_role = normalize_role($_SESSION['role'] ?? '');
$my_space_link = $is_logged_in ? dashboard_for_role($user_role) : 'login.php';

$search_query = trim($_GET['q'] ?? '');
$specialite_filter = trim($_GET['specialite'] ?? '');
$hospital_filter = (int) ($_GET['hopital_id'] ?? 0);
$region_filter = trim($_GET['region'] ?? '');

$hasHopitalTable = table_exists($db, 'hopital');
$hasSecteursTable = table_exists($db, 'secteurs');
$hasDisponibilitesTable = table_exists($db, 'disponibilites');

$hasUserActif = column_exists($db, 'utilisateurs', 'actif');
$hasUserVerification = column_exists($db, 'utilisateurs', 'verification_status');
$hasUserStatutDispo = column_exists($db, 'utilisateurs', 'statut_dispo');
$hasUserSecteurId = column_exists($db, 'utilisateurs', 'secteur_id');

$hasHopitalRegion = $hasHopitalTable && column_exists($db, 'hopital', 'region');
$hasHopitalGouvernorat = $hasHopitalTable && column_exists($db, 'hopital', 'gouvernorat');
$hasHopitalAdresse = $hasHopitalTable && column_exists($db, 'hopital', 'adresse');
$hasHopitalTelephone = $hasHopitalTable && column_exists($db, 'hopital', 'telephone');
$hasHopitalStatut = $hasHopitalTable && column_exists($db, 'hopital', 'statut');

$hospitals = [];
$regions = [];
$specialites = [];
$doctors = [];
$error = '';

try {
    if (!$hasHopitalTable) {
        $error = "La recherche de médecins est temporairement indisponible.";
    } else {
        $hospitalSelect = [
            'id',
            'nom',
            $hasHopitalRegion ? 'region' : "NULL AS region",
            $hasHopitalGouvernorat ? 'gouvernorat' : "NULL AS gouvernorat"
        ];

        $hospitalWhere = [];
        if ($hasHopitalStatut) {
            $hospitalWhere[] = "LOWER(COALESCE(statut, 'actif')) IN ('actif', 'active')";
        }

        $hospitalWhereSql = $hospitalWhere ? 'WHERE ' . implode(' AND ', $hospitalWhere) : '';

        $stmtHospitals = $db->query("\n            SELECT " . implode(', ', $hospitalSelect) . "\n            FROM hopital\n            $hospitalWhereSql\n            ORDER BY " . ($hasHopitalRegion ? 'region ASC,' : '') . " nom ASC\n        ");
        $hospitals = $stmtHospitals ? $stmtHospitals->fetchAll(PDO::FETCH_ASSOC) : [];

        $regionExpressions = [];
        if ($hasHopitalRegion) {
            $regionExpressions[] = "NULLIF(TRIM(region), '')";
        }
        if ($hasHopitalGouvernorat) {
            $regionExpressions[] = "NULLIF(TRIM(gouvernorat), '')";
        }

        if (!empty($regionExpressions)) {
            $unionQueries = [];
            foreach ($regionExpressions as $expr) {
                $unionQueries[] = "SELECT DISTINCT $expr AS region_label FROM hopital $hospitalWhereSql";
            }

            $stmtRegions = $db->query("\n                SELECT DISTINCT region_label\n                FROM (" . implode(' UNION ', $unionQueries) . ") x\n                WHERE region_label IS NOT NULL\n                ORDER BY region_label ASC\n            ");
            $regions = $stmtRegions ? $stmtRegions->fetchAll(PDO::FETCH_COLUMN) : [];
        }

        $doctorBaseWhere = [
            "u.role = 'MEDECIN'",
            "u.hopital_id IS NOT NULL"
        ];

        if ($hasUserActif) {
            $doctorBaseWhere[] = "u.actif = 1";
        }

        if ($hasUserVerification) {
            $doctorBaseWhere[] = "(u.verification_status IS NULL OR u.verification_status = 'APPROVED')";
        }

        if ($hasHopitalStatut) {
            $doctorBaseWhere[] = "LOWER(COALESCE(h.statut, 'actif')) IN ('actif', 'active')";
        }

        $stmtSpecs = $db->query("\n            SELECT DISTINCT u.specialite\n            FROM utilisateurs u\n            JOIN hopital h ON u.hopital_id = h.id\n            WHERE " . implode(' AND ', $doctorBaseWhere) . "\n              AND u.specialite IS NOT NULL\n              AND TRIM(u.specialite) <> ''\n            ORDER BY u.specialite ASC\n        ");
        $specialites = $stmtSpecs ? $stmtSpecs->fetchAll(PDO::FETCH_COLUMN) : [];

        $select = [
            "u.id",
            "u.nom",
            "u.email",
            "u.specialite",
            $hasUserStatutDispo ? "u.statut_dispo" : "NULL AS statut_dispo",
            $hasUserVerification ? "u.verification_status" : "NULL AS verification_status",
            "h.id AS hopital_id",
            "h.nom AS hopital_nom",
            $hasHopitalRegion ? "h.region" : "NULL AS region",
            $hasHopitalGouvernorat ? "h.gouvernorat" : "NULL AS gouvernorat",
            $hasHopitalAdresse ? "h.adresse" : "NULL AS adresse",
            $hasHopitalTelephone ? "h.telephone AS hopital_telephone" : "NULL AS hopital_telephone"
        ];

        $joins = [
            "JOIN hopital h ON u.hopital_id = h.id"
        ];

        if ($hasSecteursTable && $hasUserSecteurId) {
            $joins[] = "LEFT JOIN secteurs s ON u.secteur_id = s.id";
            $select[] = "s.nom AS secteur_nom";
        } else {
            $select[] = "NULL AS secteur_nom";
        }

        if ($hasDisponibilitesTable) {
            $nextSlotSql = "(\n                SELECT CONCAT(d.date, ' ', d.heure_debut)\n                FROM disponibilites d\n                WHERE d.medecin_id = u.id\n                  AND CONCAT(d.date, ' ', d.heure_debut) >= NOW()\n                  AND UPPER(COALESCE(d.statut, 'DISPONIBLE')) IN ('DISPONIBLE', 'AVAILABLE')\n                  AND NOT EXISTS (\n                      SELECT 1\n                      FROM rendez_vous r\n                      WHERE r.medecin_id = d.medecin_id\n                        AND r.date = d.date\n                        AND r.heure_debut = d.heure_debut\n                        AND UPPER(r.statut) IN ('EN_ATTENTE', 'VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE')\n                  )\n                ORDER BY d.date ASC, d.heure_debut ASC\n                LIMIT 1\n            )";
            $select[] = "$nextSlotSql AS prochain_creneau";
        } else {
            $select[] = "NULL AS prochain_creneau";
        }

        $where = $doctorBaseWhere;
        $params = [];

        if ($search_query !== '') {
            $searchParts = [
                "u.nom LIKE :q",
                "u.specialite LIKE :q",
                "h.nom LIKE :q"
            ];

            if ($hasHopitalRegion) {
                $searchParts[] = "h.region LIKE :q";
            }
            if ($hasHopitalGouvernorat) {
                $searchParts[] = "h.gouvernorat LIKE :q";
            }

            $where[] = '(' . implode(' OR ', $searchParts) . ')';
            $params[':q'] = '%' . $search_query . '%';
        }

        if ($specialite_filter !== '') {
            $where[] = "u.specialite = :specialite";
            $params[':specialite'] = $specialite_filter;
        }

        if ($hospital_filter > 0) {
            $where[] = "h.id = :hopital_id";
            $params[':hopital_id'] = $hospital_filter;
        }

        if ($region_filter !== '') {
            $regionParts = [];
            if ($hasHopitalRegion) {
                $regionParts[] = "h.region = :region";
            }
            if ($hasHopitalGouvernorat) {
                $regionParts[] = "h.gouvernorat = :region";
            }

            if (!empty($regionParts)) {
                $where[] = '(' . implode(' OR ', $regionParts) . ')';
                $params[':region'] = $region_filter;
            }
        }

        $orderBy = [];
        if ($hasDisponibilitesTable) {
            $orderBy[] = "(prochain_creneau IS NULL) ASC";
            $orderBy[] = "prochain_creneau ASC";
        }
        if ($hasHopitalRegion) {
            $orderBy[] = "h.region ASC";
        }
        $orderBy[] = "h.nom ASC";
        $orderBy[] = "u.specialite ASC";
        $orderBy[] = "u.nom ASC";

        $sql = "\n            SELECT " . implode(",\n                   ", $select) . "\n            FROM utilisateurs u\n            " . implode("\n            ", $joins) . "\n            WHERE " . implode(' AND ', $where) . "\n            ORDER BY " . implode(', ', $orderBy) . "\n        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $doctors = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $error = "Une erreur est survenue pendant la recherche des médecins.";
    $doctors = [];
}

$totalDoctors = count($doctors);
$totalHospitals = count($hospitals);
$totalSpecialites = count($specialites);
$hasActiveFilters = $search_query !== '' || $specialite_filter !== '' || $hospital_filter > 0 || $region_filter !== '';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trouver un Médecin Public | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --search-navy: #0b3b5f;
            --search-mint: #2dd4bf;
            --search-blue: #2dd4bf;
            --search-warm: #f59e0b;
            --search-red: #dc2626;
            --search-muted: #64748b;
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.24), transparent 34%),
                radial-gradient(circle at bottom right, rgba(11, 94, 215, 0.13), transparent 32%),
                linear-gradient(135deg, #f8fcff 0%, #eef9f7 52%, #f7fbff 100%);
            overflow-x: hidden;
        }

        .search-hero {
            margin-top: 118px;
            position: relative;
            overflow: hidden;
            border-radius: 34px;
            background:
                linear-gradient(135deg, rgba(255,255,255,0.90), rgba(204,251,241,0.52)),
                url('https://images.unsplash.com/photo-1519494026892-80bbd2d6fd0d?q=80&w=2053&auto=format&fit=crop') center/cover no-repeat;
            border: 1px solid rgba(255,255,255,0.78);
            box-shadow: 0 24px 70px rgba(11, 59, 95, 0.14);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
        }

        .search-hero::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.90), rgba(255,255,255,0.56));
            z-index: 0;
        }

        .search-hero > * {
            position: relative;
            z-index: 1;
        }

        .hero-icon {
            width: 82px;
            height: 82px;
            border-radius: 26px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255,255,255,0.84);
            color: var(--search-mint);
            border: 1px solid rgba(45,212,191,0.24);
            box-shadow: 0 18px 36px rgba(11,59,95,0.10);
            font-size: 2.35rem;
        }

        .filter-card {
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid rgba(255, 255, 255, 0.72);
            border-radius: 26px;
            box-shadow: 0 18px 45px rgba(11, 59, 95, 0.10);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
        }

        .form-control,
        .form-select {
            border-radius: 16px;
            border: 1px solid rgba(11, 59, 95, 0.10);
            background: rgba(248, 250, 252, 0.82);
        }

        .form-control:focus,
        .form-select:focus {
            border-color: rgba(45, 212, 191, 0.72);
            box-shadow: 0 0 0 0.25rem rgba(45, 212, 191, 0.16);
        }

        .stat-chip {
            display: inline-flex;
            align-items: center;
            gap: 0.55rem;
            padding: 0.68rem 1rem;
            border-radius: 999px;
            background: rgba(255,255,255,0.76);
            border: 1px solid rgba(255,255,255,0.78);
            color: var(--search-navy);
            font-weight: 700;
            box-shadow: 0 10px 24px rgba(11,59,95,0.08);
        }

        .doctor-card {
            position: relative;
            overflow: hidden;
            border-radius: 28px;
            background: rgba(255, 255, 255, 0.74);
            border: 1px solid rgba(255, 255, 255, 0.70);
            box-shadow: 0 18px 52px rgba(11, 59, 95, 0.10);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }

        .doctor-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 28px 76px rgba(11, 59, 95, 0.16);
            border-color: rgba(45,212,191,0.42);
        }

        .doctor-card::before {
            content: '';
            position: absolute;
            inset: 0 0 auto 0;
            height: 5px;
            background: linear-gradient(90deg, var(--search-mint), var(--search-blue));
        }

        .doctor-avatar {
            width: 78px;
            height: 78px;
            border-radius: 25px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(11,59,95,0.12), rgba(45,212,191,0.22));
            color: var(--search-navy);
            border: 1px solid rgba(11,59,95,0.08);
            font-weight: 800;
            letter-spacing: 0.04em;
            font-size: 1.35rem;
        }

        .hospital-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            padding: 0.42rem 0.72rem;
            border-radius: 999px;
            background: rgba(11, 59, 95, 0.07);
            color: var(--search-navy);
            font-size: 0.78rem;
            font-weight: 700;
        }

        .status-ok,
        .status-warning,
        .status-muted {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
            padding: 0.45rem 0.72rem;
            border-radius: 999px;
            font-size: 0.76rem;
            font-weight: 700;
        }

        .status-ok {
            background: rgba(45, 212, 191, 0.15);
            color: #0f766e;
        }

        .status-warning {
            background: rgba(245, 158, 11, 0.17);
            color: #92400e;
        }

        .status-muted {
            background: rgba(100, 116, 139, 0.13);
            color: #475569;
        }

        .next-slot-box {
            border-radius: 18px;
            background: rgba(45,212,191,0.10);
            border: 1px solid rgba(45,212,191,0.22);
            color: var(--search-navy);
        }

        .empty-state {
            border-radius: 28px;
            background: rgba(255,255,255,0.76);
            border: 1px dashed rgba(11,59,95,0.22);
            box-shadow: 0 18px 52px rgba(11, 59, 95, 0.08);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--search-navy), var(--search-mint));
            border: none;
            box-shadow: 0 12px 24px rgba(11, 94, 215, 0.18);
        }

        .btn-primary:hover {
            transform: translateY(-1px);
            filter: brightness(0.98);
        }

        .btn-outline-primary {
            color: var(--search-blue);
            border-color: rgba(11, 94, 215, 0.35);
            background: rgba(255,255,255,0.48);
        }

        .btn-outline-primary:hover {
            color: white;
            background: var(--search-blue);
            border-color: var(--search-blue);
        }

        @media (max-width: 767.98px) {
            .search-hero {
                margin-top: 100px;
                border-radius: 26px;
            }
        }
    </style>
</head>
<body>
    <div class="sahtek-transition">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>

    <div class="bg-blobs">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="navbar navbar-expand-lg glass-panel fixed-top px-3">
        <div class="container">
            <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="dashboard.php">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>

            <div class="d-flex align-items-center gap-3">
                <?php if ($is_logged_in): ?>
                    <span class="fw-bold brand-text me-2 d-none d-md-block">
                        <i class="bi bi-person-circle text-primary me-1"></i>
                        <?= e($_SESSION['nom'] ?? 'Utilisateur') ?>
                    </span>
                    <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="<?= e($my_space_link) ?>">
                        <i class="bi bi-grid-1x2 me-1"></i> Mon Espace
                    </a>
                    <a class="btn btn-outline-danger btn-sm rounded-pill px-4" href="logout.php">Déconnexion</a>
                <?php else: ?>
                    <a class="btn btn-outline-primary btn-sm rounded-pill px-4" href="login.php">Connexion</a>
                    <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="register.php">S'inscrire</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <main class="container pb-5">
        <section class="search-hero p-4 p-lg-5 mb-4 animate-slide-up">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <div class="hero-icon mb-4">
                        <i class="bi bi-hospital"></i>
                    </div>
                    <h1 class="fw-bold brand-text mb-3" style="font-size: clamp(2.2rem, 5vw, 4rem);">
                        Trouvez un médecin dans le réseau public
                    </h1>
                    <p class="text-muted fs-5 mb-0">
                        Filtrez par hôpital, région, gouvernorat ou spécialité pour réserver auprès d'un praticien rattaché à un établissement public.
                    </p>
                </div>
                <div class="col-lg-4">
                    <div class="d-flex flex-column gap-2 align-items-lg-end align-items-start">
                        <span class="stat-chip"><i class="bi bi-hospital text-primary"></i><?= e($totalHospitals) ?> hôpitaux publics</span>
                        <span class="stat-chip"><i class="bi bi-heart-pulse text-success"></i><?= e($totalSpecialites) ?> spécialités</span>
                        <span class="stat-chip"><i class="bi bi-search text-warning"></i><?= e($totalDoctors) ?> résultat(s)</span>
                    </div>
                </div>
            </div>
        </section>

        <section class="filter-card p-4 mb-5 animate-slide-up" style="animation-delay: 0.08s;">
            <form action="search_doctors.php" method="GET" class="row g-3 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label small fw-bold text-muted ms-1">Nom, spécialité ou hôpital</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-0" style="border-radius: 16px 0 0 16px;">
                            <i class="bi bi-search text-muted"></i>
                        </span>
                        <input
                            type="text"
                            name="q"
                            class="form-control border-0 py-3"
                            placeholder="Nom, cardiologie, hôpital..."
                            value="<?= e($search_query) ?>"
                            style="border-radius: 0 16px 16px 0;"
                        >
                    </div>
                </div>

                <div class="col-lg-3 col-md-6">
                    <label class="form-label small fw-bold text-muted ms-1">Hôpital public</label>
                    <select name="hopital_id" class="form-select py-3">
                        <option value="0">Tous les hôpitaux</option>
                        <?php foreach ($hospitals as $hospital): ?>
                            <?php
                                $location = trim(($hospital['region'] ?? '') ?: ($hospital['gouvernorat'] ?? ''));
                                $label = $hospital['nom'] . ($location !== '' ? ' — ' . $location : '');
                            ?>
                            <option value="<?= e($hospital['id']) ?>" <?= $hospital_filter === (int) $hospital['id'] ? 'selected' : '' ?>>
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label small fw-bold text-muted ms-1">Région / gouvernorat</label>
                    <select name="region" class="form-select py-3">
                        <option value="">Toutes les régions</option>
                        <?php foreach ($regions as $region): ?>
                            <option value="<?= e($region) ?>" <?= $region_filter === $region ? 'selected' : '' ?>>
                                <?= e($region) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-lg-2 col-md-6">
                    <label class="form-label small fw-bold text-muted ms-1">Spécialité</label>
                    <select name="specialite" class="form-select py-3">
                        <option value="">Toutes les spécialités</option>
                        <?php foreach ($specialites as $spec): ?>
                            <option value="<?= e($spec) ?>" <?= $specialite_filter === $spec ? 'selected' : '' ?>>
                                <?= e($spec) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-lg-2 col-md-12 d-grid gap-2">
                    <button type="submit" class="btn btn-primary py-3 rounded-4 fw-bold">
                        <i class="bi bi-search me-1"></i> Rechercher
                    </button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="search_doctors.php" class="btn btn-outline-secondary rounded-4 fw-semibold">
                            Réinitialiser
                        </a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <?php if ($error): ?>
            <section class="empty-state p-5 text-center animate-slide-up">
                <i class="bi bi-exclamation-triangle text-danger d-block mb-3" style="font-size: 3rem;"></i>
                <h4 class="fw-bold brand-text">Erreur de configuration</h4>
                <p class="text-muted mb-0"><?= e($error) ?></p>
            </section>
        <?php elseif (empty($doctors)): ?>
            <section class="empty-state p-5 text-center animate-slide-up">
                <i class="bi bi-search text-muted d-block mb-3" style="font-size: 3rem; opacity: 0.55;"></i>
                <h4 class="fw-bold brand-text">Aucun médecin trouvé</h4>
                <p class="text-muted mb-3">Essayez de modifier l'hôpital, la région ou la spécialité.</p>
                <a href="search_doctors.php" class="btn btn-outline-primary rounded-pill px-4">Réinitialiser la recherche</a>
            </section>
        <?php else: ?>
            <section class="row g-4">
                <?php foreach ($doctors as $index => $doc): ?>
                    <?php
                        $initials = initials_from_name($doc['nom'] ?? 'DR');
                        $delay = 0.1 + min($index, 10) * 0.04;
                        $statusBadge = doctor_status_badge($doc['statut_dispo'] ?? 'DISPONIBLE');
                        $locationParts = array_filter([
                            $doc['region'] ?? '',
                            $doc['gouvernorat'] ?? ''
                        ]);
                        $locationLabel = !empty($locationParts) ? implode(' / ', array_unique($locationParts)) : 'Région non spécifiée';
                        $bookingUrl = 'rendezvous.php?' . http_build_query([
                            'medecin_id' => (int) $doc['id'],
                            'hopital_id' => (int) $doc['hopital_id'],
                            'source' => 'search'
                        ]);
                    ?>
                    <div class="col-md-6 col-xl-4 animate-slide-up" style="animation-delay: <?= e($delay) ?>s;">
                        <article class="doctor-card p-4 h-100 d-flex flex-column">
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="doctor-avatar">
                                    <?= e($initials) ?>
                                </div>
                                <span class="<?= e($statusBadge['class']) ?>">
                                    <i class="bi <?= e($statusBadge['icon']) ?>"></i><?= e($statusBadge['label']) ?>
                                </span>
                            </div>

                            <h5 class="fw-bold brand-text mb-1"> <?= e($doc['nom']) ?></h5>
                            <p class="text-muted small mb-3">
                                <i class="bi bi-bookmark-star text-primary me-1"></i>
                                <?= e($doc['specialite'] ?: 'Spécialiste') ?>
                                <?php if (!empty($doc['secteur_nom'])): ?>
                                    <span class="d-block mt-1"><i class="bi bi-diagram-3 me-1"></i>Secteur : <?= e($doc['secteur_nom']) ?></span>
                                <?php endif; ?>
                            </p>

                            <div class="hospital-pill mb-3">
                                <i class="bi bi-hospital"></i>
                                <span><?= e($doc['hopital_nom'] ?? 'Hôpital public') ?></span>
                            </div>

                            <div class="small text-muted mb-3">
                                <div class="mb-1"><i class="bi bi-geo-alt me-1 text-primary"></i><?= e($locationLabel) ?></div>
                                <?php if (!empty($doc['adresse'])): ?>
                                    <div class="mb-1"><i class="bi bi-signpost me-1 text-primary"></i><?= e($doc['adresse']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($doc['hopital_telephone'])): ?>
                                    <div><i class="bi bi-telephone me-1 text-primary"></i><?= e($doc['hopital_telephone']) ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="next-slot-box p-3 mt-auto mb-3">
                                <div class="small text-muted fw-semibold mb-1">Prochain créneau publié</div>
                                <div class="fw-bold brand-text">
                                    <i class="bi bi-calendar2-check me-1 text-success"></i><?= e(format_slot($doc['prochain_creneau'] ?? null)) ?>
                                </div>
                            </div>

                            <div class="d-flex flex-column gap-2">
                                <?php if ($is_logged_in && $user_role === 'PATIENT'): ?>
                                    <a href="<?= e($bookingUrl) ?>" class="btn btn-primary rounded-pill w-100 fw-semibold">
                                        <i class="bi bi-calendar-plus me-1"></i> Prendre rendez-vous
                                    </a>
                                <?php elseif ($is_logged_in): ?>
                                    <button class="btn btn-outline-secondary rounded-pill w-100" disabled>
                                        Réservation réservée aux patients
                                    </button>
                                <?php else: ?>
                                    <a href="login.php" class="btn btn-outline-primary rounded-pill w-100 fw-semibold">
                                        <i class="bi bi-box-arrow-in-right me-1"></i> Connectez-vous pour réserver
                                    </a>
                                <?php endif; ?>

                                <a href="chatbot.php" class="btn btn-outline-primary rounded-pill w-100 fw-semibold">
                                    <i class="bi bi-robot me-1"></i> Demander à l'assistant IA
                                </a>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
</body>
</html>
