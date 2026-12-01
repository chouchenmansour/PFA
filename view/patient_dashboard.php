<?php
session_start();

// EMPÊCHER LA MISE EN CACHE DU NAVIGATEUR (Correction du bug de déconnexion/BFCache)
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';

// Sécurité : Uniquement pour les PATIENTS
if (!isset($_SESSION['id']) || $_SESSION['role'] !== 'PATIENT') {
    header('Location: login.php');
    exit();
}

$patient_id = (int) $_SESSION['id'];
$patientNom = $_SESSION['nom'] ?? 'Patient';

function e($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function table_exists(PDO $db, string $table): bool {
    try {
        $stmt = $db->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function column_exists(PDO $db, string $table, string $column): bool {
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

// Fonction pour humaniser les dates (Aujourd'hui, Demain)
function humanize_date($date_string) {
    if (empty($date_string)) {
        return 'Date non définie';
    }

    $date = new DateTime($date_string);
    $today = new DateTime('today');
    $tomorrow = new DateTime('tomorrow');
    $date->setTime(0, 0, 0);

    if ($date == $today) return "Aujourd'hui";
    if ($date == $tomorrow) return "Demain";

    $jours = ['Dimanche', 'Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
    $mois = ['', 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    return $jours[$date->format('w')] . ' ' . $date->format('d') . ' ' . $mois[$date->format('n')];
}

function normalize_status($value): string {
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

function rdv_badge_config($statut): array {
    $normalized = normalize_status($statut);

    switch ($normalized) {
        case 'EN_ATTENTE':
        case 'PENDING':
            return ['class' => 'bg-warning text-dark', 'text' => 'En attente secrétariat', 'icon' => 'bi-hourglass-split'];

        case 'VALIDE':
        case 'VALIDEE':
        case 'CONFIRME':
        case 'CONFIRMEE':
            return ['class' => 'bg-success text-white', 'text' => 'Confirmé', 'icon' => 'bi-check-circle-fill'];

        case 'REFUSE':
        case 'REFUSEE':
        case 'ANNULE':
        case 'ANNULEE':
            return ['class' => 'bg-danger text-white', 'text' => 'Annulé', 'icon' => 'bi-x-circle-fill'];

        default:
            return ['class' => 'bg-secondary text-white', 'text' => $statut ? ucfirst(strtolower((string) $statut)) : 'Non défini', 'icon' => 'bi-circle-fill'];
    }
}

function alerte_config($niveau): array {
    $normalized = normalize_status($niveau ?: 'INFO');

    switch ($normalized) {
        case 'CRITIQUE':
            return ['class' => 'alert-danger', 'icon' => 'bi-exclamation-triangle-fill', 'label' => 'Critique'];

        case 'AVERTISSEMENT':
        case 'WARNING':
            return ['class' => 'alert-warning', 'icon' => 'bi-exclamation-circle-fill', 'label' => 'Avertissement'];

        default:
            return ['class' => 'alert-info', 'icon' => 'bi-info-circle-fill', 'label' => 'Information'];
    }
}

function is_doctor_en_urgence($statut): bool {
    $normalized = normalize_status($statut);
    return in_array($normalized, ['EN_URGENCE', 'URGENCE', 'ENURGENCE'], true) || stripos((string) $statut, 'urgence') !== false;
}

function initials_from_name($name, int $fallbackLength = 2): string {
    $name = trim((string) $name);
    if ($name === '') {
        return 'PT';
    }

    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }

    return strtoupper(substr($name, 0, $fallbackLength));
}

// Calcul des initiales pour l'avatar
$initials = initials_from_name($patientNom);

// Compteur de notifications non lues
$unread_count = 0;
try {
    if (table_exists($db, 'notifications')) {
        $stmt_notif = $db->prepare("SELECT COUNT(*) FROM notifications WHERE utilisateur_id = :uid AND lu = 0");
        $stmt_notif->execute([':uid' => $patient_id]);
        $unread_count = (int) $stmt_notif->fetchColumn();
    }
} catch (PDOException $e) {
    $unread_count = 0;
}

// Fetch des statistiques (pour les cartes)
$total_docs = 0;
try {
    $stmt_docs = $db->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'MEDECIN'");
    $total_docs = (int) $stmt_docs->fetchColumn();
} catch (PDOException $e) {
    $total_docs = 0;
}

$total_my_rdv = 0;
try {
    $stmt_my_rdv = $db->prepare("SELECT COUNT(*) FROM rendez_vous WHERE patient_id = :pid");
    $stmt_my_rdv->execute([':pid' => $patient_id]);
    $total_my_rdv = (int) $stmt_my_rdv->fetchColumn();
} catch (PDOException $e) {
    $total_my_rdv = 0;
}

// Détection des colonnes utiles pour rester compatible avec l'ancien schéma et le nouveau schéma SaaS.
$hasUserHopitalId = column_exists($db, 'utilisateurs', 'hopital_id');
$hasRdvHopitalId = column_exists($db, 'rendez_vous', 'hopital_id');
$hasStatutDispo = column_exists($db, 'utilisateurs', 'statut_dispo');
$hasHeureFin = column_exists($db, 'rendez_vous', 'heure_fin');

// Identifier les hôpitaux liés au patient via ses rendez-vous.
// Permet d'afficher uniquement les alertes Mini Admin liées aux hôpitaux où le patient a des rendez-vous.
$patientHopitalIds = [];
try {
    if ($hasRdvHopitalId) {
        $stmt_hopitaux = $db->prepare("
            SELECT DISTINCT hopital_id
            FROM rendez_vous
            WHERE patient_id = :pid AND hopital_id IS NOT NULL
        ");
        $stmt_hopitaux->execute([':pid' => $patient_id]);
        $patientHopitalIds = array_filter(array_map('intval', $stmt_hopitaux->fetchAll(PDO::FETCH_COLUMN)));
    }

    if (empty($patientHopitalIds) && $hasUserHopitalId) {
        $stmt_hopitaux = $db->prepare("
            SELECT DISTINCT u.hopital_id
            FROM rendez_vous r
            JOIN utilisateurs u ON r.medecin_id = u.id
            WHERE r.patient_id = :pid AND u.hopital_id IS NOT NULL
        ");
        $stmt_hopitaux->execute([':pid' => $patient_id]);
        $patientHopitalIds = array_filter(array_map('intval', $stmt_hopitaux->fetchAll(PDO::FETCH_COLUMN)));
    }
} catch (PDOException $e) {
    $patientHopitalIds = [];
}

// Fetch des alertes hospitalières publiées par le Mini Admin.
$alertes_patient = [];
$alerteDateColumn = 'date_creation';
try {
    if (table_exists($db, 'alertes')) {
        $hasAlerteActive = column_exists($db, 'alertes', 'active');
        $hasAlerteAudience = column_exists($db, 'alertes', 'audience');
        $hasAlerteHopitalId = column_exists($db, 'alertes', 'hopital_id');
        $hasAlerteNiveau = column_exists($db, 'alertes', 'niveau');
        $hasAlerteDateCreation = column_exists($db, 'alertes', 'date_creation');
        $hasAlerteCreatedAt = column_exists($db, 'alertes', 'created_at');

        $alerteDateColumn = $hasAlerteDateCreation ? 'date_creation' : ($hasAlerteCreatedAt ? 'created_at' : 'id');

        $conditions = [];
        $params = [];

        if ($hasAlerteActive) {
            $conditions[] = "active = 1";
        }

        if ($hasAlerteAudience) {
            $conditions[] = "audience IN ('TOUS', 'PATIENT')";
        }

        if ($hasAlerteHopitalId) {
            if (!empty($patientHopitalIds)) {
                $placeholders = implode(',', array_fill(0, count($patientHopitalIds), '?'));
                $conditions[] = "hopital_id IN ($placeholders)";
                foreach ($patientHopitalIds as $hid) {
                    $params[] = $hid;
                }
            } else {
                $conditions[] = "1 = 0";
            }
        }

        $whereSql = !empty($conditions) ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderSql = $hasAlerteNiveau
            ? "ORDER BY CASE UPPER(COALESCE(niveau, 'INFO')) WHEN 'CRITIQUE' THEN 1 WHEN 'AVERTISSEMENT' THEN 2 WHEN 'INFO' THEN 3 ELSE 4 END ASC, `$alerteDateColumn` DESC"
            : "ORDER BY `$alerteDateColumn` DESC";

        $stmt_alertes = $db->prepare("
            SELECT *
            FROM alertes
            $whereSql
            $orderSql
            LIMIT 3
        ");
        $stmt_alertes->execute($params);
        $alertes_patient = $stmt_alertes->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    $alertes_patient = [];
}

// Fetch des rendez-vous à venir en Timeline.
$upcoming_rdvs = [];
try {
    $statutDispoSelect = $hasStatutDispo ? ", u.statut_dispo" : ", NULL AS statut_dispo";
    $heureFinSelect = $hasHeureFin ? ", r.heure_fin" : ", NULL AS heure_fin";

    $stmt_rdv = $db->prepare("
        SELECT
            r.date,
            r.heure_debut
            $heureFinSelect,
            r.statut,
            u.nom AS medecin_nom,
            u.specialite
            $statutDispoSelect
        FROM rendez_vous r
        JOIN utilisateurs u ON r.medecin_id = u.id
        WHERE r.patient_id = :pid AND r.date >= CURDATE()
        ORDER BY r.date ASC, r.heure_debut ASC
        LIMIT 5
    ");
    $stmt_rdv->execute([':pid' => $patient_id]);
    $upcoming_rdvs = $stmt_rdv->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $upcoming_rdvs = [];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tableau de bord Patient | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --primary-blue: #2dd4bf;
            --deep-medical: #0b3b5f;
            --fresh-mint: #2dd4bf;
            --soft-mint: #ccfbf1;
            --warm-accent: #fbbf24;
            --danger-soft: #fee2e2;
            --text-main: #102a43;
            --text-muted-custom: #64748b;
            --glass-bg: rgba(255, 255, 255, 0.72);
            --glass-bg-strong: rgba(255, 255, 255, 0.88);
            --glass-border: rgba(255, 255, 255, 0.48);
            --glass-shadow: 0 24px 70px rgba(11, 59, 95, 0.14);
        }

        * {
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            min-height: 100vh;
            margin: 0;
            color: var(--text-main);
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.25), transparent 32%),
                radial-gradient(circle at top right, rgba(11, 94, 215, 0.16), transparent 36%),
                linear-gradient(135deg, #f8fcff 0%, #eef9f7 50%, #f7fbff 100%);
            overflow-x: hidden;
            opacity: 0;
            transform: translateY(8px);
            transition: opacity 0.35s ease, transform 0.35s ease;
        }

        body.page-ready {
            opacity: 1;
            transform: translateY(0);
        }

        body.page-leaving {
            opacity: 0;
            transform: translateY(8px);
        }

        a {
            text-decoration: none;
        }

        .brand-text {
            color: var(--deep-medical);
        }

        .bg-blobs {
            position: fixed;
            inset: 0;
            z-index: -2;
            overflow: hidden;
            pointer-events: none;
        }

        .blob {
            position: absolute;
            width: 320px;
            height: 320px;
            border-radius: 42% 58% 64% 36% / 48% 34% 66% 52%;
            filter: blur(8px);
            opacity: 0.55;
            animation: floatBlob 18s ease-in-out infinite alternate;
        }

        .blob-1 {
            top: -90px;
            left: -70px;
            background: linear-gradient(135deg, rgba(45, 212, 191, 0.55), rgba(14, 165, 233, 0.26));
        }

        .blob-2 {
            right: -120px;
            top: 22%;
            background: linear-gradient(135deg, rgba(11, 94, 215, 0.24), rgba(45, 212, 191, 0.32));
            animation-delay: 3s;
        }

        .blob-3 {
            bottom: -140px;
            left: 38%;
            background: linear-gradient(135deg, rgba(251, 191, 36, 0.24), rgba(45, 212, 191, 0.24));
            animation-delay: 6s;
        }

        @keyframes floatBlob {
            0% {
                transform: translate3d(0, 0, 0) scale(1) rotate(0deg);
                border-radius: 42% 58% 64% 36% / 48% 34% 66% 52%;
            }
            50% {
                transform: translate3d(28px, -24px, 0) scale(1.08) rotate(12deg);
                border-radius: 58% 42% 36% 64% / 34% 54% 46% 66%;
            }
            100% {
                transform: translate3d(-18px, 24px, 0) scale(0.96) rotate(-10deg);
                border-radius: 36% 64% 52% 48% / 56% 38% 62% 44%;
            }
        }

        .glass-panel,
        .glass-card {
            background: var(--glass-bg);
            border: 1px solid var(--glass-border);
            box-shadow: var(--glass-shadow);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
        }

        .glass-card {
            border-radius: 26px;
            transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
        }

        .glass-card:hover {
            transform: translateY(-3px);
            box-shadow: 0 28px 80px rgba(11, 59, 95, 0.18);
            border-color: rgba(255, 255, 255, 0.72);
        }

        .sidebar {
            position: fixed;
            top: 20px;
            bottom: 20px;
            left: 20px;
            width: 282px;
            z-index: 20;
            display: flex;
            flex-direction: column;
            padding: 1.35rem 0;
            border-radius: 30px;
        }

        .sidebar-brand {
            color: var(--deep-medical);
        }

        .sidebar-profile {
            display: flex;
            align-items: center;
            gap: 0.9rem;
            margin: 0 1rem 1.4rem;
            padding: 0.85rem;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.58);
            border: 1px solid rgba(255, 255, 255, 0.52);
        }

        .profile-circle {
            width: 48px;
            height: 48px;
            border-radius: 17px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            letter-spacing: 0.04em;
            box-shadow: 0 12px 26px rgba(45, 212, 191, 0.22);
        }

        .sidebar .nav-link {
            display: flex;
            align-items: center;
            gap: 0.8rem;
            margin: 0.18rem 1rem;
            padding: 0.82rem 0.95rem;
            color: #486173;
            border-radius: 16px;
            font-weight: 600;
            transition: all 0.22s ease;
        }

        .sidebar .nav-link i {
            font-size: 1.05rem;
        }

        .sidebar .nav-link:hover,
        .sidebar .nav-link.active {
            color: var(--deep-medical);
            background: rgba(45, 212, 191, 0.16);
            transform: translateX(4px);
        }

        .dashboard-header {
            position: fixed;
            top: 20px;
            left: 20px;
            right: 20px;
            height: 76px;
            z-index: 15;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0 1.5rem;
            border-radius: 26px;
        }

        .main-content {
            margin-left: 0;
            padding: 116px 20px 42px;
            position: relative;
            z-index: 2;
        }

        .notification-button {
            width: 46px;
            height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.78);
            border: 1px solid rgba(255, 255, 255, 0.62);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .notification-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 16px 30px rgba(11, 59, 95, 0.14);
        }

        .notification-dot {
            width: 13px;
            height: 13px;
            background: var(--warm-accent);
            border: 2px solid white;
        }

        .hero-card {
            position: relative;
            overflow: hidden;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.88), rgba(204, 251, 241, 0.48));
        }

        .hero-card::after {
            content: '';
            position: absolute;
            right: -70px;
            top: -90px;
            width: 240px;
            height: 240px;
            border-radius: 50%;
            background: rgba(45, 212, 191, 0.18);
        }

        .hero-card > * {
            position: relative;
            z-index: 1;
        }

        .quick-card {
            min-height: 250px;
            display: flex;
            flex-direction: column;
            padding: 1.45rem;
        }

        .quick-card .btn {
            margin-top: auto;
        }

        .icon-circle {
            width: 66px;
            height: 66px;
            border-radius: 22px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.55rem;
            margin-inline: auto;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--deep-medical), var(--fresh-mint));
            border: none;
            box-shadow: 0 12px 24px rgba(11, 94, 215, 0.18);
        }

        .btn-primary:hover {
            filter: brightness(0.98);
            transform: translateY(-1px);
        }

        .btn-outline-primary {
            color: var(--primary-blue);
            border-color: rgba(11, 94, 215, 0.35);
            background: rgba(255, 255, 255, 0.42);
        }

        .btn-outline-primary:hover {
            color: #fff;
            background: var(--primary-blue);
            border-color: var(--primary-blue);
        }

        .actualites-stack {
            display: grid;
            gap: 0.8rem;
        }

        .actualites-alert {
            border: 1px solid rgba(255, 255, 255, 0.58);
            border-radius: 22px;
            box-shadow: 0 16px 38px rgba(11, 59, 95, 0.10);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            overflow: hidden;
        }

        .actualites-alert::before {
            content: '';
            position: absolute;
            inset: 0 auto 0 0;
            width: 5px;
            background: currentColor;
            opacity: 0.65;
        }

        .alert-icon-shell {
            width: 44px;
            height: 44px;
            border-radius: 16px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.55);
            flex: 0 0 auto;
        }

        .sahtek-timeline {
            position: relative;
            padding-left: 1.45rem;
            margin-left: 0.45rem;
        }

        .sahtek-timeline::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0.45rem;
            bottom: 0.6rem;
            width: 3px;
            border-radius: 999px;
            background: linear-gradient(180deg, rgba(45, 212, 191, 0.85), rgba(11, 94, 215, 0.18));
        }

        .timeline-item {
            position: relative;
            padding-left: 1.25rem;
            margin-bottom: 1.45rem;
        }

        .timeline-item:last-child {
            margin-bottom: 0;
        }

        .timeline-dot {
            position: absolute;
            left: -2.05rem;
            top: 0.35rem;
            width: 18px;
            height: 18px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--fresh-mint), var(--primary-blue));
            border: 4px solid rgba(255, 255, 255, 0.95);
            box-shadow: 0 0 0 5px rgba(45, 212, 191, 0.18), 0 12px 24px rgba(11, 59, 95, 0.14);
        }

        .timeline-card {
            background: rgba(255, 255, 255, 0.66);
            border: 1px solid rgba(255, 255, 255, 0.58);
            border-radius: 22px;
            padding: 1rem;
            transition: transform 0.22s ease, background 0.22s ease;
        }

        .timeline-card:hover {
            transform: translateX(4px);
            background: rgba(255, 255, 255, 0.82);
        }

        .timeline-date {
            color: var(--primary-blue);
            font-size: 0.92rem;
            text-transform: capitalize;
            letter-spacing: 0.01em;
        }

        .doctor-avatar {
            width: 54px;
            height: 54px;
            border-radius: 18px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--deep-medical);
            background: rgba(255, 255, 255, 0.88);
            border: 1px solid rgba(11, 59, 95, 0.08);
            box-shadow: 0 10px 24px rgba(11, 59, 95, 0.10);
            font-weight: 800;
            letter-spacing: 0.04em;
        }

        .doctor-warning {
            border-radius: 18px;
            border: 1px solid rgba(251, 191, 36, 0.42);
            background: rgba(251, 191, 36, 0.16);
            color: #7c5200;
        }

        .empty-state {
            border: 1px dashed rgba(11, 94, 215, 0.24);
            background: rgba(255, 255, 255, 0.48);
            border-radius: 22px;
            padding: 1.4rem;
        }

        .animate-slide-up {
            opacity: 0;
            transform: translateY(16px);
            animation: slideUp 0.62s ease forwards;
        }

        @keyframes slideUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (max-width: 991.98px) {
            .sidebar {
                position: relative;
                top: auto;
                bottom: auto;
                left: auto;
                width: auto;
                margin: 16px;
            }

            .dashboard-header {
                position: sticky;
                top: 12px;
                left: auto;
                right: auto;
                margin: 0 16px;
            }

            .main-content {
                margin-left: 0;
                padding: 24px 16px 36px;
            }
        }

        @media (max-width: 575.98px) {
            .dashboard-header {
                height: auto;
                padding: 1rem;
                align-items: flex-start;
                gap: 0.8rem;
            }

            .timeline-card .d-flex.justify-content-between {
                flex-direction: column;
                gap: 0.9rem;
            }

            .appointment-badges {
                align-self: flex-start;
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
                <h4 class="mb-0 fw-bold brand-text">Tableau de bord Patient</h4>
                <small class="text-muted">Suivi des rendez-vous, alertes hospitalières et parcours de soins</small>
            </div>
        </div>

        <div class="d-flex align-items-center gap-3">
            <a class="notification-button rounded-circle position-relative shadow-sm" href="notifications.php" aria-label="Notifications">
                <i class="bi bi-bell fs-5" style="color: var(--primary-blue);"></i>
                <?php if ($unread_count > 0): ?>
                    <span class="position-absolute top-0 start-100 translate-middle rounded-circle notification-dot"></span>
                <?php endif; ?>
            </a>
            <a class="btn btn-outline-danger btn-sm rounded-pill px-3" href="logout.php">
                <i class="bi bi-box-arrow-right me-1"></i> Déconnexion
            </a>
        </div>
    </header>

    <main class="main-content">
        <?php if (!empty($alertes_patient)): ?>
            <section class="actualites-stack mb-4 animate-slide-up" style="animation-delay: 0.04s;" aria-label="Alertes hospitalières">
                <?php foreach ($alertes_patient as $index => $alerte): ?>
                    <?php
                        $alerteCfg = alerte_config($alerte['niveau'] ?? 'INFO');
                        $alerteDateRaw = $alerte[$alerteDateColumn] ?? ($alerte['date_creation'] ?? ($alerte['created_at'] ?? null));
                        $alerteDate = $alerteDateRaw ? date('d/m/Y à H:i', strtotime($alerteDateRaw)) : null;
                    ?>
                    <div class="alert <?= e($alerteCfg['class']) ?> alert-dismissible fade show actualites-alert position-relative mb-0" role="alert">
                        <div class="d-flex gap-3 align-items-start pe-4">
                            <span class="alert-icon-shell">
                                <i class="bi <?= e($alerteCfg['icon']) ?> fs-4"></i>
                            </span>
                            <div>
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <strong class="text-uppercase small">Alerte hospitalière</strong>
                                    <span class="badge rounded-pill bg-light text-dark border"><?= e($alerteCfg['label']) ?></span>
                                    <?php if ($alerteDate): ?>
                                        <span class="small opacity-75"><i class="bi bi-clock me-1"></i><?= e($alerteDate) ?></span>
                                    <?php endif; ?>
                                </div>
                                <h6 class="fw-bold mb-1"><?= e($alerte['titre'] ?? 'Alerte hospitalière') ?></h6>
                                <p class="mb-0 small fw-medium"><?= e($alerte['message'] ?? '') ?></p>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fermer"></button>
                    </div>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <section class="glass-card hero-card p-4 p-lg-5 mb-4 animate-slide-up" style="animation-delay: 0.08s;">
            <div class="row align-items-center g-4">
                <div class="col-lg-8">
                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle mb-3 px-3 py-2">
                        <i class="bi bi-shield-check me-1"></i> Espace patient sécurisé
                    </span>
                    <h1 class="fw-bold brand-text mb-2" style="font-size: clamp(2rem, 4vw, 3.25rem);">
                        Bonjour, <?= e(explode(' ', trim($patientNom))[0] ?: 'Patient') ?>
                    </h1>
                    <p class="text-muted fs-5 mb-0">
                        Consultez vos rendez-vous, suivez votre parcours de soins et recevez les alertes liées à vos hôpitaux.
                    </p>
                </div>
                <div class="col-lg-4">
                    <div class="glass-card p-3 shadow-sm" style="background: rgba(255,255,255,0.54);">
                        <div class="d-flex align-items-center gap-3">
                            <div class="icon-circle" style="margin-inline: 0; background: rgba(45,212,191,0.18); color: var(--fresh-mint);">
                                <i class="bi bi-activity"></i>
                            </div>
                            <div>
                                <small class="text-muted fw-semibold">Prochaines consultations</small>
                                <div class="fw-bold fs-4 brand-text"><?= count($upcoming_rdvs) ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section class="row g-4">
            <div class="col-md-6 col-xl-3">
                <div class="glass-card quick-card text-center h-100 animate-slide-up" style="animation-delay: 0.14s;">
                    <div class="icon-circle mb-3 shadow-sm" style="background: rgba(45,212,191,0.16); color: var(--fresh-mint);">
                        <i class="bi bi-search"></i>
                    </div>
                    <h5 class="fw-bold brand-text">Trouver un médecin</h5>
                    <p class="text-muted small mb-4">Recherchez parmi nos <?= e($total_docs) ?> spécialistes qualifiés.</p>
                    <a href="search_doctors.php" class="btn btn-outline-primary rounded-pill w-100 fw-semibold">Rechercher</a>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="glass-card quick-card text-center h-100 animate-slide-up" style="animation-delay: 0.18s;">
                    <div class="icon-circle mb-3 shadow-sm" style="background: rgba(11, 59, 95, 0.10); color: var(--deep-medical);">
                        <i class="bi bi-calendar-check"></i>
                    </div>
                    <h5 class="fw-bold brand-text">Mes Rendez-vous</h5>
                    <p class="text-muted small mb-4">Vous avez <?= e($total_my_rdv) ?> rendez-vous dans votre historique.</p>
                    <a href="rendezvous.php" class="btn btn-primary rounded-pill w-100 fw-semibold">Gérer mes rendez-vous</a>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="glass-card quick-card text-center h-100 animate-slide-up" style="animation-delay: 0.22s;">
                    <div class="icon-circle mb-3 shadow-sm" style="background: rgba(251, 191, 36, 0.16); color: var(--warm-accent);">
                        <i class="bi bi-person-badge"></i>
                    </div>
                    <h5 class="fw-bold brand-text">Mon Profil</h5>
                    <p class="text-muted small mb-4">Mettez à jour vos informations personnelles.</p>
                    <a href="user_profile.php" class="btn btn-outline-primary rounded-pill w-100 fw-semibold">Modifier le profil</a>
                </div>
            </div>

            <div class="col-md-6 col-xl-3">
                <div class="glass-card quick-card text-center h-100 animate-slide-up" style="animation-delay: 0.26s;">
                    <div class="icon-circle mb-3 shadow-sm" style="background: rgba(45, 212, 191, 0.16); color: var(--fresh-mint);">
                        <i class="bi bi-robot"></i>
                    </div>
                    <h5 class="fw-bold brand-text">Assistant IA</h5>
                    <p class="text-muted small mb-4">Posez vos questions de santé à notre assistant intelligent.</p>
                    <a href="chatbot.php" class="btn btn-primary rounded-pill w-100 d-flex justify-content-center align-items-center gap-2 fw-semibold">
                        <i class="bi bi-chat-dots"></i> Démarrer chat
                    </a>
                </div>
            </div>
        </section>

        <section class="mt-5 glass-card p-4 p-lg-5 animate-slide-up" style="animation-delay: 0.34s;">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle mb-2 px-3 py-2">
                        <i class="bi bi-signpost-split me-1"></i> Timeline
                    </span>
                    <h5 class="fw-bold brand-text mb-0">Votre Parcours de Soins</h5>
                    <small class="text-muted">Vos prochaines consultations classées par date.</small>
                </div>
                <a href="rendezvous.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                    Tout voir <i class="bi bi-arrow-right ms-1"></i>
                </a>
            </div>

            <div class="sahtek-timeline">
                <?php if (empty($upcoming_rdvs)): ?>
                    <div class="empty-state text-muted fw-medium">
                        <div class="d-flex align-items-center gap-3">
                            <div class="icon-circle" style="width: 52px; height: 52px; margin-inline: 0; background: rgba(11, 94, 215, 0.08); color: var(--primary-blue);">
                                <i class="bi bi-calendar2-x"></i>
                            </div>
                            <div>
                                <div class="fw-bold brand-text">Aucune consultation prévue</div>
                                <small>Vous pouvez rechercher un médecin et réserver un nouveau rendez-vous.</small>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <?php foreach ($upcoming_rdvs as $rdv): ?>
                        <?php
                            $badge = rdv_badge_config($rdv['statut'] ?? '');
                            $isUrgence = is_doctor_en_urgence($rdv['statut_dispo'] ?? '');
                            $doctorName = $rdv['medecin_nom'] ?? 'Médecin';
                            $docInitials = initials_from_name($doctorName);
                            $heureDebut = !empty($rdv['heure_debut']) ? date('H:i', strtotime($rdv['heure_debut'])) : '--:--';
                            $heureFin = !empty($rdv['heure_fin']) ? date('H:i', strtotime($rdv['heure_fin'])) : null;
                            $timeLabel = $heureFin ? $heureDebut . ' - ' . $heureFin : $heureDebut;
                        ?>

                        <article class="timeline-item">
                            <span class="timeline-dot" aria-hidden="true"></span>

                            <div class="timeline-date fw-bold mb-2 d-flex align-items-center gap-2">
                                <i class="bi bi-calendar-event"></i>
                                <span><?= e(humanize_date($rdv['date'] ?? null)) ?> à <?= e($timeLabel) ?></span>
                            </div>

                            <div class="timeline-card">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div class="d-flex align-items-start gap-3">
                                        <div class="doctor-avatar">
                                            <?= e($docInitials) ?>
                                        </div>
                                        <div>
                                            <h6 class="mb-1 fw-bold brand-text">
                                                Consultation en <?= e($rdv['specialite'] ?? 'Médecine') ?>
                                            </h6>
                                            <p class="mb-2 text-muted fw-medium" style="font-size: 0.92rem;">
                                                <i class="bi bi-person-badge me-1"></i> <?= e($doctorName) ?>
                                            </p>
                                            <div class="small text-muted d-flex flex-wrap gap-3">
                                                <span><i class="bi bi-clock me-1"></i><?= e($timeLabel) ?></span>
                                                <span><i class="bi bi-calendar3 me-1"></i><?= e(humanize_date($rdv['date'] ?? null)) ?></span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="appointment-badges d-flex flex-column align-items-end gap-2">
                                        <span class="badge rounded-pill px-3 py-2 fw-semibold shadow-sm <?= e($badge['class']) ?>">
                                            <i class="bi <?= e($badge['icon']) ?> me-1"></i><?= e($badge['text']) ?>
                                        </span>

                                        <?php if ($isUrgence): ?>
                                            <span class="badge rounded-pill bg-warning text-dark px-3 py-2 fw-semibold shadow-sm">
                                                <i class="bi bi-exclamation-triangle-fill me-1"></i> En Urgence
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if ($isUrgence): ?>
                                    <div class="doctor-warning mt-3 p-3 small fw-medium">
                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                                        <strong>Attention :</strong> votre médecin est actuellement signalé comme <strong>En Urgence</strong>. Le rendez-vous peut subir un retard ou une reprogrammation par le secrétariat.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            document.body.classList.add('page-ready');

            const links = document.querySelectorAll('a[href]:not([target]):not([href^="#"]):not([href^="javascript:"])');

            links.forEach(function (link) {
                link.addEventListener('click', function (event) {
                    const href = link.getAttribute('href');

                    if (!href || href === '#' || link.classList.contains('no-transition')) {
                        return;
                    }

                    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                        return;
                    }

                    event.preventDefault();
                    document.body.classList.add('page-leaving');

                    setTimeout(function () {
                        window.location.href = href;
                    }, 220);
                });
            });
        });
    </script>
</body>
</html>
