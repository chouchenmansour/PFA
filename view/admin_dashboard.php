<?php
// view/admin_dashboard.php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';
$cnx = $db;

if (!isset($_SESSION['id']) || !isset($_SESSION['role']) || strtoupper((string) $_SESSION['role']) !== 'ADMIN') {
    header('Location: login.php');
    exit();
}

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

function redirect_with_msg(string $msg, string $tab = ''): void
{
    $url = 'admin_dashboard.php?msg=' . urlencode($msg);
    if ($tab !== '') {
        $url .= '&tab=' . urlencode($tab);
    }
    header('Location: ' . $url);
    exit();
}

function initials_from_name($name, string $fallback = 'AD'): string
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

function normalize_status($value): string
{
    $value = strtoupper(trim((string) $value));
    $value = str_replace(['-', ' '], '_', $value);
    return preg_replace('/_+/', '_', $value);
}

function insert_dynamic(PDO $db, string $table, array $data): bool
{
    if (empty($data)) {
        return false;
    }

    $columns = array_keys($data);
    $quotedColumns = array_map(fn($column) => '`' . $column . '`', $columns);
    $placeholders = [];
    $params = [];

    foreach ($data as $column => $value) {
        $placeholder = ':p_' . $column;
        $placeholders[] = $placeholder;
        $params[$placeholder] = $value;
    }

    $sql = "INSERT INTO `$table` (" . implode(', ', $quotedColumns) . ") VALUES (" . implode(', ', $placeholders) . ")";
    $stmt = $db->prepare($sql);
    return $stmt->execute($params);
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

function fetch_sector_name(PDO $db, int $secteurId, int $hopitalId): ?string
{
    if ($secteurId <= 0 || !table_exists($db, 'secteurs')) {
        return null;
    }

    $stmt = $db->prepare("SELECT nom FROM secteurs WHERE id = :id AND hopital_id = :hid LIMIT 1");
    $stmt->execute([
        ':id' => $secteurId,
        ':hid' => $hopitalId
    ]);

    $name = $stmt->fetchColumn();
    return $name !== false ? (string) $name : null;
}

function validate_sector(PDO $db, int $secteurId, int $hopitalId): bool
{
    if ($secteurId <= 0 || !table_exists($db, 'secteurs')) {
        return false;
    }

    $stmt = $db->prepare("SELECT id FROM secteurs WHERE id = :id AND hopital_id = :hid LIMIT 1");
    $stmt->execute([
        ':id' => $secteurId,
        ':hid' => $hopitalId
    ]);

    return (bool) $stmt->fetchColumn();
}

function role_label(string $role): string
{
    return match ($role) {
        'MEDECIN' => 'Médecin',
        'SECRETAIRE' => 'Secrétaire',
        default => $role
    };
}

function staff_status_label($status): string
{
    return match ((string) $status) {
        'DISPONIBLE' => 'Disponible',
        'INDISPONIBLE' => 'Indisponible',
        'URGENCE' => 'En Urgence',
        default => $status ? (string) $status : '—'
    };
}

$admin_id = (int) $_SESSION['id'];
$adminNom = $_SESSION['nom'] ?? 'Admin';
$msg = $_GET['msg'] ?? '';
$activeTab = $_GET['tab'] ?? 'staff';
if (!in_array($activeTab, ['staff', 'patients', 'news', 'sectors'], true)) {
    $activeTab = 'staff';
}
$blockingError = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

$hasHopitalTable = table_exists($cnx, 'hopital');
$hasUtilisateurs = table_exists($cnx, 'utilisateurs');
$hasRendezVous = table_exists($cnx, 'rendez_vous');
$hasAlertes = table_exists($cnx, 'alertes');
$hasAnnonces = table_exists($cnx, 'annonces');
$hasSecteurs = table_exists($cnx, 'secteurs');

$hasUserHopitalId = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'hopital_id');
$hasUserSecteurId = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'secteur_id');
$hasTelephone = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'telephone');
$hasSpecialite = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'specialite');
$hasPoste = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'poste');
$hasStatutDispo = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'statut_dispo');
$hasActif = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'actif');
$hasDeletedAt = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'deleted_at');
$hasDeletedBy = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'deleted_by');
$hasVerificationStatus = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'verification_status');
$hasDoctorDocument = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'doctor_document_path');
$hasMedicalFile = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'medical_file');
$hasVerifiedBy = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'verified_by');
$hasVerifiedAt = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'verified_at');
$hasRejectionReason = $hasUtilisateurs && column_exists($cnx, 'utilisateurs', 'rejection_reason');
$passwordColumn = $hasUtilisateurs ? first_existing_column($cnx, 'utilisateurs', ['mot_de_passe', 'password', 'motdepasse']) : null;

$hasRdvHopitalId = $hasRendezVous && column_exists($cnx, 'rendez_vous', 'hopital_id');
$hasRdvSecteurId = $hasRendezVous && column_exists($cnx, 'rendez_vous', 'secteur_id');

$annoncesHasCreePar = $hasAnnonces && column_exists($cnx, 'annonces', 'cree_par');
$annoncesHasDateCreation = $hasAnnonces && column_exists($cnx, 'annonces', 'date_creation');
$annoncesHasCreatedAt = $hasAnnonces && column_exists($cnx, 'annonces', 'created_at');
$annoncesHasHopitalId = $hasAnnonces && column_exists($cnx, 'annonces', 'hopital_id');
$annoncesHasSecteurId = $hasAnnonces && column_exists($cnx, 'annonces', 'secteur_id');
$annoncesHasActive = $hasAnnonces && column_exists($cnx, 'annonces', 'active');
$annoncesHasUpdatedAt = $hasAnnonces && column_exists($cnx, 'annonces', 'updated_at');
$annoncesHasUpdatedBy = $hasAnnonces && column_exists($cnx, 'annonces', 'updated_by');

$alertesHasCreePar = $hasAlertes && column_exists($cnx, 'alertes', 'cree_par');
$alertesHasDateCreation = $hasAlertes && column_exists($cnx, 'alertes', 'date_creation');
$alertesHasHopitalId = $hasAlertes && column_exists($cnx, 'alertes', 'hopital_id');
$alertesHasSecteurId = $hasAlertes && column_exists($cnx, 'alertes', 'secteur_id');
$alertesHasActive = $hasAlertes && column_exists($cnx, 'alertes', 'active');
$alertesHasUpdatedAt = $hasAlertes && column_exists($cnx, 'alertes', 'updated_at');
$alertesHasUpdatedBy = $hasAlertes && column_exists($cnx, 'alertes', 'updated_by');

if (!$hasUtilisateurs) {
    $blockingError = "Cet espace doit être finalisé avant utilisation.";
} elseif (!$hasUserHopitalId) {
    $blockingError = "La colonne utilisateurs.hopital_id est obligatoire pour l'Admin local.";
} elseif (!$hasHopitalTable) {
    $blockingError = "Cet espace doit être finalisé avant utilisation.";
} elseif (!$passwordColumn) {
    $blockingError = "Aucune colonne de mot de passe reconnue dans utilisateurs.";
}

$admin = null;
$hopital_id = null;
$hopital = [
    'id' => null,
    'nom' => 'Hôpital local',
    'adresse' => '',
    'region' => '',
    'gouvernorat' => '',
    'telephone' => '',
    'email' => '',
    'statut' => ''
];

if (!$blockingError) {
    $stmtAdmin = $cnx->prepare("SELECT id, nom, email, role, hopital_id FROM utilisateurs WHERE id = :id AND role = 'ADMIN' LIMIT 1");
    $stmtAdmin->execute([':id' => $admin_id]);
    $admin = $stmtAdmin->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        header('Location: login.php');
        exit();
    }

    if (empty($admin['hopital_id'])) {
        $blockingError = "Cet administrateur n'est rattaché à aucun hôpital.";
    } else {
        $hopital_id = (int) $admin['hopital_id'];
        $_SESSION['hopital_id'] = $hopital_id;
        $adminNom = $admin['nom'] ?: $adminNom;

        $stmtHopital = $cnx->prepare("SELECT * FROM hopital WHERE id = :id LIMIT 1");
        $stmtHopital->execute([':id' => $hopital_id]);
        $foundHopital = $stmtHopital->fetch(PDO::FETCH_ASSOC);

        if ($foundHopital) {
            $hopital = array_merge($hopital, $foundHopital);
        } else {
            $hopital['id'] = $hopital_id;
            $hopital['nom'] = 'Hôpital #' . $hopital_id;
        }
    }
}

if (!$blockingError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $postedToken)) {
        redirect_with_msg('csrf', $activeTab);
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create_sector') {
            if (!$hasSecteurs) {
                redirect_with_msg('missing_secteurs', 'sectors');
            }

            $nomSecteur = trim($_POST['nom_secteur'] ?? '');
            if ($nomSecteur === '') {
                redirect_with_msg('invalid', 'sectors');
            }

            $stmt = $cnx->prepare("INSERT IGNORE INTO secteurs (hopital_id, nom) VALUES (:hid, :nom)");
            $stmt->execute([
                ':hid' => $hopital_id,
                ':nom' => $nomSecteur
            ]);

            redirect_with_msg('sector_created', 'sectors');
        }

        if ($action === 'create_staff') {
            $allowedRoles = ['MEDECIN', 'SECRETAIRE'];
            $role = strtoupper(trim($_POST['role'] ?? ''));
            $nom = trim($_POST['nom'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $telephone = trim($_POST['telephone'] ?? '');
            $poste = trim($_POST['poste'] ?? '');
            $specialite = trim($_POST['specialite'] ?? '');
            $secteurId = (int) ($_POST['secteur_id'] ?? 0);
            $statutDispo = $_POST['statut_dispo'] ?? 'DISPONIBLE';

            if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || !in_array($role, $allowedRoles, true)) {
                redirect_with_msg('invalid', 'staff');
            }

            if ($hasUserSecteurId && $hasSecteurs) {
                if ($secteurId <= 0 || !validate_sector($cnx, $secteurId, $hopital_id)) {
                    redirect_with_msg('invalid_sector', 'staff');
                }
            } else {
                $secteurId = 0;
            }

            $stmtEmail = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email LIMIT 1");
            $stmtEmail->execute([':email' => $email]);
            if ($stmtEmail->fetchColumn()) {
                redirect_with_msg('email_exists', 'staff');
            }

            if ($hasUserSecteurId && $secteurId > 0 && $specialite === '') {
                $sectorName = fetch_sector_name($cnx, $secteurId, $hopital_id);
                if ($sectorName) {
                    $specialite = $sectorName;
                }
            }

            if (!in_array($statutDispo, ['DISPONIBLE', 'INDISPONIBLE', 'URGENCE'], true)) {
                $statutDispo = 'DISPONIBLE';
            }

            $data = [
                'nom' => $nom,
                'email' => $email,
                $passwordColumn => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'hopital_id' => $hopital_id
            ];

            if ($hasTelephone) {
                $data['telephone'] = $telephone !== '' ? $telephone : null;
            }
            if ($hasPoste) {
                $data['poste'] = $poste !== '' ? $poste : null;
            }
            if ($hasSpecialite) {
                $data['specialite'] = $role === 'MEDECIN' ? ($specialite !== '' ? $specialite : null) : null;
            }
            if ($hasUserSecteurId) {
                $data['secteur_id'] = $secteurId > 0 ? $secteurId : null;
            }
            if ($hasStatutDispo) {
                $data['statut_dispo'] = $role === 'MEDECIN' ? $statutDispo : 'DISPONIBLE';
            }
            if ($hasActif) {
                $data['actif'] = 1;
            }
            if ($hasVerificationStatus) {
                $data['verification_status'] = $role === 'MEDECIN' ? 'APPROVED' : null;
            }
            if ($hasVerifiedBy && $role === 'MEDECIN') {
                $data['verified_by'] = $admin_id;
            }
            if ($hasVerifiedAt && $role === 'MEDECIN') {
                $data['verified_at'] = date('Y-m-d H:i:s');
            }

            insert_dynamic($cnx, 'utilisateurs', $data);
            redirect_with_msg($role === 'MEDECIN' ? 'doctor_created' : 'secretary_created', 'staff');
        }

        if ($action === 'update_staff') {
            $allowedRoles = ['MEDECIN', 'SECRETAIRE'];
            $userId = (int) ($_POST['user_id'] ?? 0);
            $role = strtoupper(trim($_POST['role'] ?? ''));
            $nom = trim($_POST['nom'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $telephone = trim($_POST['telephone'] ?? '');
            $poste = trim($_POST['poste'] ?? '');
            $specialite = trim($_POST['specialite'] ?? '');
            $secteurId = (int) ($_POST['secteur_id'] ?? 0);
            $statutDispo = $_POST['statut_dispo'] ?? 'DISPONIBLE';

            if ($userId <= 0 || $nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, $allowedRoles, true)) {
                redirect_with_msg('invalid', 'staff');
            }

            if ($password !== '' && strlen($password) < 8) {
                redirect_with_msg('password_short', 'staff');
            }

            $stmtTarget = $cnx->prepare("SELECT id FROM utilisateurs WHERE id = :id AND hopital_id = :hid AND role IN ('MEDECIN', 'SECRETAIRE') LIMIT 1");
            $stmtTarget->execute([
                ':id' => $userId,
                ':hid' => $hopital_id
            ]);
            if (!$stmtTarget->fetchColumn()) {
                redirect_with_msg('forbidden', 'staff');
            }

            if ($hasUserSecteurId && $hasSecteurs) {
                if ($secteurId <= 0 || !validate_sector($cnx, $secteurId, $hopital_id)) {
                    redirect_with_msg('invalid_sector', 'staff');
                }
            } else {
                $secteurId = 0;
            }

            $stmtEmail = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id <> :id LIMIT 1");
            $stmtEmail->execute([
                ':email' => $email,
                ':id' => $userId
            ]);
            if ($stmtEmail->fetchColumn()) {
                redirect_with_msg('email_exists', 'staff');
            }

            if ($hasUserSecteurId && $secteurId > 0 && $specialite === '') {
                $sectorName = fetch_sector_name($cnx, $secteurId, $hopital_id);
                if ($sectorName) {
                    $specialite = $sectorName;
                }
            }

            if (!in_array($statutDispo, ['DISPONIBLE', 'INDISPONIBLE', 'URGENCE'], true)) {
                $statutDispo = 'DISPONIBLE';
            }

            $data = [
                'nom' => $nom,
                'email' => $email,
                'role' => $role
            ];

            if ($password !== '') {
                $data[$passwordColumn] = password_hash($password, PASSWORD_DEFAULT);
            }
            if ($hasTelephone) {
                $data['telephone'] = $telephone !== '' ? $telephone : null;
            }
            if ($hasPoste) {
                $data['poste'] = $poste !== '' ? $poste : null;
            }
            if ($hasSpecialite) {
                $data['specialite'] = $role === 'MEDECIN' ? ($specialite !== '' ? $specialite : null) : null;
            }
            if ($hasUserSecteurId) {
                $data['secteur_id'] = $secteurId > 0 ? $secteurId : null;
            }
            if ($hasStatutDispo) {
                $data['statut_dispo'] = $role === 'MEDECIN' ? $statutDispo : 'DISPONIBLE';
            }
            if ($hasVerificationStatus) {
                $data['verification_status'] = $role === 'MEDECIN' ? 'APPROVED' : null;
            }

            update_dynamic(
                $cnx,
                'utilisateurs',
                $data,
                "id = :where_id AND hopital_id = :where_hid AND role IN ('MEDECIN', 'SECRETAIRE')",
                [':where_id' => $userId, ':where_hid' => $hopital_id]
            );

            redirect_with_msg('updated', 'staff');
        }

        if ($action === 'toggle_staff') {
            if (!$hasActif) {
                redirect_with_msg('missing_actif', 'staff');
            }

            $userId = (int) ($_POST['user_id'] ?? 0);
            $targetActif = (int) ($_POST['target_actif'] ?? 0) === 1 ? 1 : 0;
            if ($userId <= 0) {
                redirect_with_msg('invalid', 'staff');
            }

            $data = ['actif' => $targetActif];
            if ($hasDeletedAt) {
                $data['deleted_at'] = $targetActif === 1 ? null : date('Y-m-d H:i:s');
            }
            if ($hasDeletedBy) {
                $data['deleted_by'] = $targetActif === 1 ? null : $admin_id;
            }

            update_dynamic(
                $cnx,
                'utilisateurs',
                $data,
                "id = :where_id AND hopital_id = :where_hid AND role IN ('MEDECIN', 'SECRETAIRE')",
                [':where_id' => $userId, ':where_hid' => $hopital_id]
            );

            redirect_with_msg($targetActif === 1 ? 'reactivated' : 'deactivated', 'staff');
        }

        if ($action === 'approve_doctor' || $action === 'reject_doctor') {
            if (!$hasVerificationStatus) {
                redirect_with_msg('missing_verification', 'staff');
            }

            $doctorId = (int) ($_POST['doctor_id'] ?? 0);
            $reason = trim($_POST['rejection_reason'] ?? '');
            if ($doctorId <= 0) {
                redirect_with_msg('invalid', 'staff');
            }

            $data = [];
            if ($action === 'approve_doctor') {
                $data['verification_status'] = 'APPROVED';
                if ($hasActif) {
                    $data['actif'] = 1;
                }
                if ($hasVerifiedBy) {
                    $data['verified_by'] = $admin_id;
                }
                if ($hasVerifiedAt) {
                    $data['verified_at'] = date('Y-m-d H:i:s');
                }
                if ($hasRejectionReason) {
                    $data['rejection_reason'] = null;
                }
            } else {
                $data['verification_status'] = 'REJECTED';
                if ($hasActif) {
                    $data['actif'] = 0;
                }
                if ($hasRejectionReason) {
                    $data['rejection_reason'] = $reason !== '' ? $reason : 'Document refusé par l\'admin local.';
                }
            }

            update_dynamic(
                $cnx,
                'utilisateurs',
                $data,
                "id = :where_id AND hopital_id = :where_hid AND role = 'MEDECIN'",
                [':where_id' => $doctorId, ':where_hid' => $hopital_id]
            );

            redirect_with_msg($action === 'approve_doctor' ? 'doctor_approved' : 'doctor_rejected', 'staff');
        }

        if ($action === 'create_annonce') {
            if (!$hasAnnonces) {
                redirect_with_msg('missing_annonces', 'news');
            }

            $titre = trim($_POST['titre'] ?? '');
            $message = trim($_POST['message'] ?? '');
            $type = strtoupper(trim($_POST['type'] ?? 'ANNONCE'));
            $audience = strtoupper(trim($_POST['audience'] ?? 'TOUS'));
            $secteurId = (int) ($_POST['secteur_id'] ?? 0);

            if ($titre === '' || $message === '') {
                redirect_with_msg('invalid', 'news');
            }

            if (!in_array($type, ['ANNONCE', 'CAMPAGNE', 'EQUIPEMENT', 'URGENT'], true)) {
                $type = 'ANNONCE';
            }
            if (!in_array($audience, ['TOUS', 'PATIENT', 'MEDECIN', 'SECRETAIRE'], true)) {
                $audience = 'TOUS';
            }

            if ($annoncesHasSecteurId && $secteurId > 0 && !validate_sector($cnx, $secteurId, $hopital_id)) {
                redirect_with_msg('invalid_sector', 'news');
            }

            $data = [
                'titre' => $titre,
                'message' => $message,
                'type' => $type,
                'audience' => $audience
            ];

            if ($annoncesHasCreePar) {
                $data['cree_par'] = $admin_id;
            }
            if ($annoncesHasDateCreation) {
                $data['date_creation'] = date('Y-m-d H:i:s');
            }
            if ($annoncesHasHopitalId) {
                $data['hopital_id'] = $hopital_id;
            }
            if ($annoncesHasSecteurId) {
                $data['secteur_id'] = $secteurId > 0 ? $secteurId : null;
            }
            if ($annoncesHasCreatedAt) {
                $data['created_at'] = date('Y-m-d H:i:s');
            }
            if ($annoncesHasActive) {
                $data['active'] = 1;
            }

            insert_dynamic($cnx, 'annonces', $data);
            redirect_with_msg('annonce_created', 'news');
        }

        if ($action === 'deactivate_annonce') {
            if (!$hasAnnonces || !$annoncesHasActive) {
                redirect_with_msg('missing_active', 'news');
            }

            $annonceId = (int) ($_POST['annonce_id'] ?? 0);
            if ($annonceId <= 0) {
                redirect_with_msg('invalid', 'news');
            }

            $data = ['active' => 0];
            if ($annoncesHasUpdatedAt) {
                $data['updated_at'] = date('Y-m-d H:i:s');
            }
            if ($annoncesHasUpdatedBy) {
                $data['updated_by'] = $admin_id;
            }

            $where = "id = :where_id";
            $params = [':where_id' => $annonceId];
            if ($annoncesHasHopitalId) {
                $where .= " AND hopital_id = :where_hid";
                $params[':where_hid'] = $hopital_id;
            }

            update_dynamic($cnx, 'annonces', $data, $where, $params);
            redirect_with_msg('annonce_deactivated', 'news');
        }

        if ($action === 'create_alerte') {
            if (!$hasAlertes) {
                redirect_with_msg('missing_alertes', 'news');
            }

            $titre = trim($_POST['titre'] ?? '');
            $message = trim($_POST['message'] ?? '');
            $niveau = strtoupper(trim($_POST['niveau'] ?? 'INFO'));
            $audience = strtoupper(trim($_POST['audience'] ?? 'TOUS'));
            $secteurId = (int) ($_POST['secteur_id'] ?? 0);

            if ($titre === '' || $message === '') {
                redirect_with_msg('invalid', 'news');
            }

            if (!in_array($niveau, ['INFO', 'AVERTISSEMENT', 'CRITIQUE'], true)) {
                $niveau = 'INFO';
            }
            if (!in_array($audience, ['TOUS', 'PATIENT', 'MEDECIN', 'SECRETAIRE'], true)) {
                $audience = 'TOUS';
            }
            if ($alertesHasSecteurId && $secteurId > 0 && !validate_sector($cnx, $secteurId, $hopital_id)) {
                redirect_with_msg('invalid_sector', 'news');
            }

            $data = [
                'titre' => $titre,
                'message' => $message,
                'niveau' => $niveau,
                'audience' => $audience
            ];

            if ($alertesHasCreePar) {
                $data['cree_par'] = $admin_id;
            }
            if ($alertesHasDateCreation) {
                $data['date_creation'] = date('Y-m-d H:i:s');
            }
            if ($alertesHasActive) {
                $data['active'] = 1;
            }
            if ($alertesHasHopitalId) {
                $data['hopital_id'] = $hopital_id;
            }
            if ($alertesHasSecteurId) {
                $data['secteur_id'] = $secteurId > 0 ? $secteurId : null;
            }

            insert_dynamic($cnx, 'alertes', $data);
            redirect_with_msg('alerte_created', 'news');
        }

        if ($action === 'deactivate_alerte') {
            if (!$hasAlertes || !$alertesHasActive) {
                redirect_with_msg('missing_active', 'news');
            }

            $alerteId = (int) ($_POST['alerte_id'] ?? 0);
            if ($alerteId <= 0) {
                redirect_with_msg('invalid', 'news');
            }

            $data = ['active' => 0];
            if ($alertesHasUpdatedAt) {
                $data['updated_at'] = date('Y-m-d H:i:s');
            }
            if ($alertesHasUpdatedBy) {
                $data['updated_by'] = $admin_id;
            }

            $where = "id = :where_id";
            $params = [':where_id' => $alerteId];
            if ($alertesHasHopitalId) {
                $where .= " AND hopital_id = :where_hid";
                $params[':where_hid'] = $hopital_id;
            }

            update_dynamic($cnx, 'alertes', $data, $where, $params);
            redirect_with_msg('alerte_deactivated', 'news');
        }
    } catch (PDOException $e) {
        redirect_with_msg('error', $activeTab);
    }
}

$secteurs = [];
$staff = [];
$patients = [];
$annonces = [];
$alertes = [];
$stats = [
    'medecins' => 0,
    'secretaires' => 0,
    'patients' => 0,
    'rdv' => 0,
    'annonces' => 0,
    'alertes' => 0,
    'pending_doctors' => 0
];

if (!$blockingError) {
    if ($hasSecteurs) {
        $stmtSecteurs = $cnx->prepare("SELECT id, nom FROM secteurs WHERE hopital_id = :hid ORDER BY nom ASC");
        $stmtSecteurs->execute([':hid' => $hopital_id]);
        $secteurs = $stmtSecteurs->fetchAll(PDO::FETCH_ASSOC);
    }

    $staffColumns = ['id', 'nom', 'email', 'role', 'hopital_id'];
    if ($hasTelephone) $staffColumns[] = 'telephone';
    if ($hasSpecialite) $staffColumns[] = 'specialite';
    if ($hasPoste) $staffColumns[] = 'poste';
    if ($hasUserSecteurId) $staffColumns[] = 'secteur_id';
    if ($hasStatutDispo) $staffColumns[] = 'statut_dispo';
    if ($hasActif) $staffColumns[] = 'actif';
    if ($hasVerificationStatus) $staffColumns[] = 'verification_status';
    if ($hasDoctorDocument) $staffColumns[] = 'doctor_document_path';
    if ($hasMedicalFile) $staffColumns[] = 'medical_file';
    if ($hasMedicalFile) $staffColumns[] = 'medical_note';

    $search = trim($_GET['search'] ?? '');
    $whereParts = ["u.hopital_id = :hid", "u.role IN ('MEDECIN', 'SECRETAIRE')"];
    $params = [':hid' => $hopital_id];

    if ($search !== '') {
        $searchParts = ["u.nom LIKE :search", "u.email LIKE :search", "u.role LIKE :search"];
        if ($hasSpecialite) $searchParts[] = "u.specialite LIKE :search";
        if ($hasTelephone) $searchParts[] = "u.telephone LIKE :search";
        if ($hasPoste) $searchParts[] = "u.poste LIKE :search";
        $whereParts[] = '(' . implode(' OR ', $searchParts) . ')';
        $params[':search'] = '%' . $search . '%';
    }

    $selectStaff = 'u.`' . implode('`, u.`', $staffColumns) . '`';
    if ($hasSecteurs && $hasUserSecteurId) {
        $selectStaff .= ', s.nom AS secteur_nom';
        $joinSector = "LEFT JOIN secteurs s ON s.id = u.secteur_id AND s.hopital_id = u.hopital_id";
    } else {
        $selectStaff .= ', NULL AS secteur_nom';
        $joinSector = '';
    }

    $stmtStaff = $cnx->prepare("\n        SELECT $selectStaff\n        FROM utilisateurs u\n        $joinSector\n        WHERE " . implode(' AND ', $whereParts) . "\n        ORDER BY FIELD(u.role, 'MEDECIN', 'SECRETAIRE'), u.nom ASC\n    ");
    $stmtStaff->execute($params);
    $staff = $stmtStaff->fetchAll(PDO::FETCH_ASSOC);

    $stmtMed = $cnx->prepare("SELECT COUNT(*) FROM utilisateurs WHERE hopital_id = :hid AND role = 'MEDECIN'" . ($hasActif ? " AND actif = 1" : ""));
    $stmtMed->execute([':hid' => $hopital_id]);
    $stats['medecins'] = (int) $stmtMed->fetchColumn();

    $stmtSec = $cnx->prepare("SELECT COUNT(*) FROM utilisateurs WHERE hopital_id = :hid AND role = 'SECRETAIRE'" . ($hasActif ? " AND actif = 1" : ""));
    $stmtSec->execute([':hid' => $hopital_id]);
    $stats['secretaires'] = (int) $stmtSec->fetchColumn();

    if ($hasVerificationStatus) {
        $stmtPending = $cnx->prepare("SELECT COUNT(*) FROM utilisateurs WHERE hopital_id = :hid AND role = 'MEDECIN' AND verification_status = 'PENDING'");
        $stmtPending->execute([':hid' => $hopital_id]);
        $stats['pending_doctors'] = (int) $stmtPending->fetchColumn();
    }

    if ($hasRendezVous) {
        $patientPhoneSelect = $hasTelephone ? 'p.telephone' : 'NULL AS telephone';
        $patientPhoneGroup = $hasTelephone ? ', p.telephone' : '';
        $stmtPatients = $cnx->prepare("\n            SELECT\n                p.id,\n                p.nom,\n                p.email,\n                $patientPhoneSelect,\n                COUNT(r.id) AS total_rdv,\n                MAX(CONCAT(r.date, ' ', r.heure_debut)) AS dernier_rdv\n            FROM rendez_vous r\n            JOIN utilisateurs p ON p.id = r.patient_id AND p.role = 'PATIENT'\n            JOIN utilisateurs m ON m.id = r.medecin_id AND m.role = 'MEDECIN'\n            WHERE m.hopital_id = :hid\n            GROUP BY p.id, p.nom, p.email $patientPhoneGroup\n            ORDER BY dernier_rdv DESC\n            LIMIT 100\n        ");
        $stmtPatients->execute([':hid' => $hopital_id]);
        $patients = $stmtPatients->fetchAll(PDO::FETCH_ASSOC);
        $stats['patients'] = count($patients);

        if ($hasRdvHopitalId) {
            $stmtRdv = $cnx->prepare("SELECT COUNT(*) FROM rendez_vous WHERE hopital_id = :hid");
            $stmtRdv->execute([':hid' => $hopital_id]);
        } else {
            $stmtRdv = $cnx->prepare("\n                SELECT COUNT(*)\n                FROM rendez_vous r\n                JOIN utilisateurs m ON r.medecin_id = m.id\n                WHERE m.hopital_id = :hid\n            ");
            $stmtRdv->execute([':hid' => $hopital_id]);
        }
        $stats['rdv'] = (int) $stmtRdv->fetchColumn();
    }

    if ($hasAnnonces) {
        $annonceWhere = [];
        $annonceParams = [];
        if ($annoncesHasHopitalId) {
            $annonceWhere[] = "hopital_id = :hid";
            $annonceParams[':hid'] = $hopital_id;
        }
        if ($annoncesHasActive) {
            $annonceWhere[] = "active = 1";
        }
        $annonceWhereSql = $annonceWhere ? 'WHERE ' . implode(' AND ', $annonceWhere) : '';
        $annonceOrderColumn = $annoncesHasDateCreation ? 'date_creation' : ($annoncesHasCreatedAt ? 'created_at' : 'id');

        $stmtAnnonces = $cnx->prepare("SELECT * FROM annonces $annonceWhereSql ORDER BY `$annonceOrderColumn` DESC LIMIT 20");
        $stmtAnnonces->execute($annonceParams);
        $annonces = $stmtAnnonces->fetchAll(PDO::FETCH_ASSOC);
        $stats['annonces'] = count($annonces);
    }

    if ($hasAlertes) {
        $alerteWhere = [];
        $alerteParams = [];
        if ($alertesHasHopitalId) {
            $alerteWhere[] = "hopital_id = :hid";
            $alerteParams[':hid'] = $hopital_id;
        }
        if ($alertesHasActive) {
            $alerteWhere[] = "active = 1";
        }
        $alerteWhereSql = $alerteWhere ? 'WHERE ' . implode(' AND ', $alerteWhere) : '';
        $alerteOrder = $alertesHasDateCreation
            ? "ORDER BY FIELD(niveau, 'CRITIQUE', 'AVERTISSEMENT', 'INFO'), date_creation DESC"
            : "ORDER BY id DESC";

        $stmtAlertes = $cnx->prepare("SELECT * FROM alertes $alerteWhereSql $alerteOrder LIMIT 20");
        $stmtAlertes->execute($alerteParams);
        $alertes = $stmtAlertes->fetchAll(PDO::FETCH_ASSOC);
        $stats['alertes'] = count($alertes);
    }
}

$adminInitials = initials_from_name($adminNom);
$hopitalName = $hopital['nom'] ?? ('Hôpital #' . $hopital_id);

$toastMessages = [
    'doctor_created' => ['success', 'Médecin créé dans votre hôpital.'],
    'secretary_created' => ['success', 'Secrétaire créé dans votre hôpital.'],
    'updated' => ['success', 'Compte local mis à jour.'],
    'deactivated' => ['warning', 'Compte désactivé.'],
    'reactivated' => ['success', 'Compte réactivé.'],
    'doctor_approved' => ['success', 'Médecin approuvé.'],
    'doctor_rejected' => ['warning', 'Médecin refusé.'],
    'sector_created' => ['success', 'Secteur créé.'],
    'annonce_created' => ['success', 'Actualité publiée.'],
    'annonce_deactivated' => ['warning', 'Actualité désactivée.'],
    'alerte_created' => ['success', 'Alerte publiée.'],
    'alerte_deactivated' => ['warning', 'Alerte désactivée.'],
    'email_exists' => ['warning', 'Cet email existe déjà.'],
    'invalid_sector' => ['danger', 'Secteur invalide pour cet hôpital.'],
    'missing_secteurs' => ['danger', 'La gestion des secteurs n’est pas encore disponible.'],
    'missing_annonces' => ['danger', 'Les actualités ne sont pas encore disponibles.'],
    'missing_alertes' => ['danger', 'Les alertes ne sont pas encore disponibles.'],
    'missing_active' => ['danger', 'La colonne active est absente. Impossible de désactiver sans suppression.'],
    'missing_actif' => ['danger', 'La colonne actif est absente. Impossible de désactiver un compte.'],
    'missing_verification' => ['danger', 'La colonne verification_status est absente.'],
    'password_short' => ['danger', 'Le mot de passe doit contenir au moins 8 caractères.'],
    'forbidden' => ['danger', 'Action refusée : ressource hors de votre hôpital.'],
    'csrf' => ['danger', 'Session expirée. Rechargez la page.'],
    'invalid' => ['danger', 'Données invalides.'],
    'error' => ['danger', 'Une erreur est survenue.']
];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Local | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --navy: #0b3b5f;
            --mint: #2dd4bf;
            --orange: #f59e0b;
            --red: #dc2626;
            --indigo: #2dd4bf;
            --glass: rgba(255,255,255,0.70);
            --border: rgba(255,255,255,0.62);
        }

        body {
            min-height: 100vh;
            background: radial-gradient(circle at top left, rgba(45,212,191,.24), transparent 34%),
                        radial-gradient(circle at bottom right, rgba(245,158,11,.12), transparent 32%),
                        linear-gradient(135deg,#f8fcff 0%,#eef9f7 52%,#f7fbff 100%);
            overflow-x: hidden;
        }

        .brand-text { color: var(--navy); }
        .glass-soft {
            background: var(--glass);
            border: 1px solid var(--border);
            border-radius: 24px;
            box-shadow: 0 18px 48px rgba(11,59,95,.08);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }
        .metric-card { transition: transform .2s ease, box-shadow .2s ease; }
        .metric-card:hover { transform: translateY(-3px); box-shadow: 0 22px 58px rgba(11,59,95,.12); }
        .scope-pill {
            display: inline-flex;
            align-items: center;
            gap: .45rem;
            border-radius: 999px;
            background: rgba(45,212,191,.14);
            border: 1px solid rgba(45,212,191,.28);
            color: #0f766e;
            padding: .45rem .8rem;
            font-size: .78rem;
            font-weight: 700;
        }
        .staff-avatar {
            width: 44px; height: 44px; min-width: 44px;
            border-radius: 16px;
            display: flex; align-items: center; justify-content: center;
            color: white; font-weight: 800; letter-spacing: .04em;
            background: linear-gradient(135deg, var(--navy), var(--mint));
        }
        .table > :not(caption) > * > * { background: transparent; }
        .row-soft { border-bottom: 1px solid rgba(11,59,95,.06); }
        .row-soft:hover { background: rgba(255,255,255,.42); }
        .form-control, .form-select { border-radius: 14px; }
        .btn-primary { background: linear-gradient(135deg,#0b3b5f,#2dd4bf); border: none; }
        .btn-primary:hover { filter: brightness(.98); transform: translateY(-1px); }
        .btn-mint { background: var(--mint); color: white; border: none; }
        .btn-mint:hover { background: #14b8a6; color: white; }
        .sidebar-logout { color: #dc2626 !important; border-radius: 14px; transition: all .22s ease; }
        .sidebar-logout:hover { background: rgba(220,38,38,.08); transform: translateX(4px); }
        .news-card { border-left: 4px solid var(--mint); }
        .news-card.URGENT, .news-card.CRITIQUE { border-left-color: var(--red); }
        .news-card.CAMPAGNE, .news-card.AVERTISSEMENT { border-left-color: var(--orange); }
        .readonly-box { background: rgba(11,59,95,.05); border: 1px dashed rgba(11,59,95,.14); border-radius: 18px; }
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
                <h6 class="mb-0 fw-bold brand-text" style="font-size:.9rem;"><?= e($adminNom) ?></h6>
                <small class="text-muted" style="font-size:.75rem;">Admin local</small>
            </div>
        </div>

        <?php if (!$blockingError): ?>
            <div class="px-3 mb-3">
                <div class="scope-pill w-100 justify-content-center text-truncate">
                    <i class="bi bi-hospital"></i>
                    <span class="text-truncate"><?= e($hopitalName) ?></span>
                </div>
            </div>
        <?php endif; ?>

        <div class="nav flex-column flex-grow-1">
            <?php if (!$blockingError): ?>
                <a class="nav-link <?= $activeTab === 'staff' ? 'active' : '' ?>" href="#staff" data-no-transition data-bs-toggle="pill" data-bs-target="#staff" role="tab"><i class="bi bi-people"></i> Personnel</a>
                <a class="nav-link <?= $activeTab === 'patients' ? 'active' : '' ?>" href="#patients" data-no-transition data-bs-toggle="pill" data-bs-target="#patients" role="tab"><i class="bi bi-person-lines-fill"></i> Patients</a>
                <a class="nav-link <?= $activeTab === 'news' ? 'active' : '' ?>" href="#news" data-no-transition data-bs-toggle="pill" data-bs-target="#news" role="tab"><i class="bi bi-megaphone"></i> Actualités</a>
                <a class="nav-link <?= $activeTab === 'sectors' ? 'active' : '' ?>" href="#sectors" data-no-transition data-bs-toggle="pill" data-bs-target="#sectors" role="tab"><i class="bi bi-diagram-3"></i> Secteurs</a>
                <a class="nav-link" href="admin_doctor_verifications.php"><i class="bi bi-patch-check"></i> Validation médecins</a>
            <?php endif; ?>
        </div>

        <div class="nav flex-column mt-auto px-3">
            <hr class="text-muted opacity-25">
            <a class="nav-link sidebar-logout" href="logout.php"><i class="bi bi-box-arrow-right"></i> Déconnexion</a>
        </div>
    </nav>

    <header class="dashboard-header glass-panel shadow-sm">
        <div>
            <h4 class="mb-0 fw-bold brand-text">Panneau Admin Local</h4>
            <small class="text-muted">Gestion de l'hôpital, du personnel, des patients et des actualités.</small>
        </div>
        <?php if (!$blockingError): ?>
            <div class="d-flex flex-wrap gap-2">
                <button class="btn btn-primary rounded-pill px-4 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalCreateDoctor">
                    <i class="bi bi-heart-pulse"></i> Médecin
                </button>
                <button class="btn btn-primary rounded-pill px-4 d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#modalCreateSecretary">
                    <i class="bi bi-person-vcard"></i> Secrétaire
                </button>
            </div>
        <?php endif; ?>
    </header>

    <main class="main-content">
        <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;">
            <?php if ($msg && isset($toastMessages[$msg])): ?>
                <?php [$toastType, $toastText] = $toastMessages[$msg]; ?>
                <div class="toast text-bg-<?= e($toastType) ?> border-0 show align-items-center">
                    <div class="d-flex">
                        <div class="toast-body"><i class="bi bi-info-circle me-2"></i><?= e($toastText) ?></div>
                        <button class="btn-close <?= $toastType === 'warning' ? '' : 'btn-close-white' ?> me-2 m-auto" data-bs-dismiss="toast"></button>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if ($blockingError): ?>
            <section class="glass-soft p-4 border-start border-4 border-danger">
                <h5 class="fw-bold brand-text"><i class="bi bi-shield-exclamation me-2 text-danger"></i>Espace indisponible</h5>
                <p class="mb-0">Cet espace doit être finalisé avant utilisation. Contactez l'administrateur technique.</p>
            </section>
        <?php else: ?>
            <section class="glass-soft p-4 p-lg-5 mb-4" style="background:linear-gradient(135deg,rgba(255,255,255,.86),rgba(204,251,241,.42));">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <span class="scope-pill mb-3"><i class="bi bi-shield-lock-fill"></i> Portée locale stricte</span>
                        <h1 class="fw-bold brand-text mb-2" style="font-size:clamp(2rem,4vw,3rem);">
                            <?= e($hopitalName) ?>
                        </h1>
                        <p class="text-muted fs-5 mb-0">
                            Gérez les médecins, secrétaires, secteurs, actualités et comptes patients liés à cet hôpital.
                        </p>
                    </div>
                    <div class="glass-soft p-3" style="min-width:260px;background:rgba(255,255,255,.58);">
                        <div class="d-flex align-items-center gap-3">
                            <div class="staff-avatar"><i class="bi bi-hospital fs-4"></i></div>
                            <div>
                                <small class="text-muted fw-semibold">Hôpital actif</small>
                                <div class="fw-bold brand-text"><?= e($hopitalName) ?></div>
                                <small class="text-muted">ID #<?= e($hopital_id) ?></small>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="row g-4 mb-4">
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-heart-pulse-fill fs-2" style="color:var(--mint);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['medecins']) ?></h2>
                        <small class="text-muted fw-semibold">Médecins</small>
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-person-vcard-fill fs-2" style="color:var(--orange);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['secretaires']) ?></h2>
                        <small class="text-muted fw-semibold">Secrétaires</small>
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-people-fill fs-2" style="color:var(--navy);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['patients']) ?></h2>
                        <small class="text-muted fw-semibold">Patients liés</small>
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-calendar-check-fill fs-2" style="color:var(--indigo);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['rdv']) ?></h2>
                        <small class="text-muted fw-semibold">RDV hôpital</small>
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-megaphone-fill fs-2" style="color:var(--mint);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['annonces']) ?></h2>
                        <small class="text-muted fw-semibold">Actualités</small>
                    </div>
                </div>
                <div class="col-md-4 col-xl-2">
                    <div class="glass-soft metric-card p-4 text-center h-100">
                        <i class="bi bi-exclamation-triangle-fill fs-2" style="color:var(--red);"></i>
                        <h2 class="fw-bold brand-text mb-0 mt-2"><?= e($stats['alertes']) ?></h2>
                        <small class="text-muted fw-semibold">Alertes</small>
                    </div>
                </div>
            </section>

            <div class="tab-content">
                <section class="tab-pane fade <?= $activeTab === 'staff' ? 'show active' : '' ?>" id="staff" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3">
                        <div>
                            <h2 class="fw-bold brand-text mb-1">Personnel hospitalier</h2>
                            <p class="text-muted mb-0">Créez et modifiez les comptes médecins et secrétaires de cet hôpital.</p>
                        </div>
                        <form method="GET" class="d-flex gap-2" style="max-width:460px;width:100%;">
                            <input type="hidden" name="tab" value="staff">
                            <input type="text" class="form-control rounded-pill" name="search" placeholder="Rechercher nom, email, spécialité..." value="<?= e($_GET['search'] ?? '') ?>">
                            <button class="btn btn-primary rounded-pill px-4" type="submit"><i class="bi bi-search"></i></button>
                            <?php if (!empty($_GET['search'])): ?><a href="admin_dashboard.php?tab=staff" class="btn btn-outline-secondary rounded-pill px-3">✕</a><?php endif; ?>
                        </form>
                    </div>

                    <div class="glass-soft p-4">
                        <div class="table-responsive">
                            <table class="table table-borderless align-middle mb-0">
                                <thead style="border-bottom:2px solid rgba(11,59,95,.06);">
                                    <tr>
                                        <th class="text-muted pb-3">Compte</th>
                                        <th class="text-muted pb-3">Rôle</th>
                                        <th class="text-muted pb-3">Secteur</th>
                                        <th class="text-muted pb-3">Statut</th>
                                        <th class="text-muted pb-3">Vérification</th>
                                        <th class="text-end text-muted pb-3">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($staff as $user): ?>
                                    <?php
                                        $isActive = !$hasActif || (int)($user['actif'] ?? 1) === 1;
                                        $role = $user['role'];
                                        $status = $user['statut_dispo'] ?? '—';
                                        $verification = $user['verification_status'] ?? ($role === 'MEDECIN' ? 'APPROVED' : '—');
                                        $docPath = $user['doctor_document_path'] ?? ($user['medical_file'] ?? '');
                                    ?>
                                    <tr class="row-soft">
                                        <td class="py-4">
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="staff-avatar" style="background:<?= $role === 'MEDECIN' ? 'linear-gradient(135deg,#0b3b5f,#2dd4bf)' : 'linear-gradient(135deg,#f59e0b,#0b3b5f)' ?>;">
                                                    <?= e(initials_from_name($user['nom'] ?? '', 'ST')) ?>
                                                </div>
                                                <div>
                                                    <div class="fw-bold brand-text"><?= e($user['nom'] ?? '') ?></div>
                                                    <small class="text-muted"><?= e($user['email'] ?? '') ?></small>
                                                    <?php if (!$isActive): ?><span class="badge bg-secondary ms-2">Désactivé</span><?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="badge rounded-pill px-3 py-2" style="<?= $role === 'MEDECIN' ? 'background:rgba(45,212,191,.15);color:#0d9488;' : 'background:rgba(245,158,11,.15);color:#b45309;' ?>">
                                                <?= e(role_label($role)) ?>
                                            </span>
                                            <?php if ($role === 'MEDECIN' && !empty($user['specialite'])): ?>
                                                <div><small class="text-muted"><?= e($user['specialite']) ?></small></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="text-muted"><?= e($user['secteur_nom'] ?? '—') ?></span>
                                        </td>
                                        <td>
                                            <?php if ($role === 'MEDECIN' && $hasStatutDispo): ?>
                                                <?php
                                                    $style = match ((string)$status) {
                                                        'DISPONIBLE' => 'background:rgba(45,212,191,.15);color:#0d9488;',
                                                        'URGENCE' => 'background:rgba(220,38,38,.12);color:#dc2626;',
                                                        default => 'background:rgba(245,158,11,.15);color:#b45309;'
                                                    };
                                                ?>
                                                <span class="badge rounded-pill px-3 py-2" style="<?= e($style) ?>"><?= e(staff_status_label($status)) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($role === 'MEDECIN' && $hasVerificationStatus): ?>
                                                <?php
                                                    $vStyle = match ((string)$verification) {
                                                        'PENDING' => 'bg-warning text-dark',
                                                        'REJECTED' => 'bg-danger text-white',
                                                        'APPROVED' => 'bg-success text-white',
                                                        default => 'bg-secondary text-white'
                                                    };
                                                ?>
                                                <span class="badge rounded-pill <?= e($vStyle) ?> px-3 py-2"><?= e($verification) ?></span>
                                                <?php if ($docPath): ?>
                                                    <a class="small ms-2" href="<?= e($docPath) ?>" target="_blank">Document</a>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <button class="btn btn-sm btn-outline-primary rounded-circle" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalEdit<?= e($user['id']) ?>" title="Modifier">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <?php if ($hasActif): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="toggle_staff">
                                                    <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                                                    <input type="hidden" name="target_actif" value="<?= $isActive ? 0 : 1 ?>">
                                                    <button class="btn btn-sm <?= $isActive ? 'btn-outline-warning' : 'btn-outline-success' ?> rounded-circle" style="width:36px;height:36px;padding:0;" title="<?= $isActive ? 'Désactiver' : 'Réactiver' ?>">
                                                        <i class="bi <?= $isActive ? 'bi-pause-circle' : 'bi-play-circle' ?>"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                            <?php if ($role === 'MEDECIN' && $hasVerificationStatus && $verification === 'PENDING'): ?>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="approve_doctor">
                                                    <input type="hidden" name="doctor_id" value="<?= e($user['id']) ?>">
                                                    <button class="btn btn-sm btn-success rounded-circle" style="width:36px;height:36px;padding:0;" title="Approuver"><i class="bi bi-check-lg"></i></button>
                                                </form>
                                                <form method="POST" class="d-inline">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="reject_doctor">
                                                    <input type="hidden" name="doctor_id" value="<?= e($user['id']) ?>">
                                                    <button class="btn btn-sm btn-danger rounded-circle" style="width:36px;height:36px;padding:0;" title="Refuser"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($staff)): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-5">Aucun médecin ou secrétaire trouvé dans cet hôpital.</td></tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="tab-pane fade <?= $activeTab === 'patients' ? 'show active' : '' ?>" id="patients" role="tabpanel">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h2 class="fw-bold brand-text mb-1">Patients liés à l'hôpital</h2>
                            <p class="text-muted mb-0">Consultez les patients liés aux médecins de votre hôpital.</p>
                        </div>
                        <div class="readonly-box p-3 small text-muted">
                            <i class="bi bi-hospital me-1"></i> Patients ayant un rendez-vous dans cet hôpital.
                        </div>
                    </div>

                    <div class="glass-soft p-4">
                        <div class="table-responsive">
                            <table class="table table-borderless align-middle mb-0">
                                <thead style="border-bottom:2px solid rgba(11,59,95,.06);">
                                    <tr>
                                        <th class="text-muted pb-3">Patient</th>
                                        <th class="text-muted pb-3">Contact</th>
                                        <th class="text-muted pb-3">Total RDV</th>
                                        <th class="text-muted pb-3">Dernier RDV</th>
                                        <th class="text-end text-muted pb-3">Permission</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($patients as $patient): ?>
                                        <tr class="row-soft">
                                            <td class="py-4">
                                                <div class="d-flex align-items-center gap-3">
                                                    <div class="staff-avatar" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);">
                                                        <?= e(initials_from_name($patient['nom'] ?? '', 'PT')) ?>
                                                    </div>
                                                    <div>
                                                        <div class="fw-bold brand-text"><?= e($patient['nom'] ?? '') ?></div>
                                                        <small class="text-muted">#<?= e($patient['id'] ?? '') ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="text-muted"><?= e($patient['email'] ?? '') ?></div>
                                                <small class="text-muted"><?= e($patient['telephone'] ?? '') ?></small>
                                            </td>
                                            <td><span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill"><?= e($patient['total_rdv'] ?? 0) ?></span></td>
                                            <td class="text-muted"><?= !empty($patient['dernier_rdv']) ? e(date('d/m/Y H:i', strtotime($patient['dernier_rdv']))) : '—' ?></td>
                                            <td class="text-end"><span class="badge bg-secondary-subtle text-secondary px-3 py-2 rounded-pill">Consultation</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($patients)): ?>
                                        <tr><td colspan="5" class="text-center text-muted py-5">Aucun patient lié à cet hôpital pour le moment.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>

                <section class="tab-pane fade <?= $activeTab === 'news' ? 'show active' : '' ?>" id="news" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <div class="glass-soft p-4 mb-4">
                                <h5 class="fw-bold brand-text mb-3"><i class="bi bi-megaphone me-2 text-primary"></i>Publier une Actualité</h5>
                                <?php if (!$hasAnnonces): ?>
                                    <div class="alert alert-warning">Les actualités ne sont pas encore disponibles.</div>
                                <?php else: ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="create_annonce">
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Titre</label>
                                            <input type="text" name="titre" class="form-control bg-light border-0" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Message</label>
                                            <textarea name="message" class="form-control bg-light border-0" rows="3" required></textarea>
                                        </div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Type</label>
                                                <select name="type" class="form-select bg-light border-0">
                                                    <option value="ANNONCE">Annonce</option>
                                                    <option value="CAMPAGNE">Campagne</option>
                                                    <option value="EQUIPEMENT">Equipement</option>
                                                    <option value="URGENT">Urgent</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Audience</label>
                                                <select name="audience" class="form-select bg-light border-0">
                                                    <option value="TOUS">Tous</option>
                                                    <option value="PATIENT">Patients</option>
                                                    <option value="MEDECIN">Médecins</option>
                                                    <option value="SECRETAIRE">Secrétaires</option>
                                                </select>
                                            </div>
                                        </div>
                                        <?php if ($annoncesHasSecteurId && $hasSecteurs): ?>
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Secteur <span class="text-muted fw-normal">(optionnel)</span></label>
                                                <select name="secteur_id" class="form-select bg-light border-0">
                                                    <option value="0">Tout l'hôpital</option>
                                                    <?php foreach ($secteurs as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['nom']) ?></option><?php endforeach; ?>
                                                </select>
                                            </div>
                                        <?php endif; ?>
                                        <button class="btn btn-primary rounded-pill px-4 w-100"><i class="bi bi-send me-1"></i>Publier l'actualité</button>
                                    </form>
                                <?php endif; ?>
                            </div>

                            <div class="glass-soft p-4">
                                <h5 class="fw-bold brand-text mb-3"><i class="bi bi-broadcast me-2 text-danger"></i>Publier une Alerte</h5>
                                <?php if (!$hasAlertes): ?>
                                    <div class="alert alert-warning">Les alertes ne sont pas encore disponibles.</div>
                                <?php else: ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="create_alerte">
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Titre</label>
                                            <input type="text" name="titre" class="form-control bg-light border-0" required>
                                        </div>
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Message</label>
                                            <textarea name="message" class="form-control bg-light border-0" rows="3" required></textarea>
                                        </div>
                                        <div class="row g-3 mb-3">
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Niveau</label>
                                                <select name="niveau" class="form-select bg-light border-0">
                                                    <option value="INFO">Info</option>
                                                    <option value="AVERTISSEMENT">Avertissement</option>
                                                    <option value="CRITIQUE">Critique</option>
                                                </select>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label fw-semibold">Audience</label>
                                                <select name="audience" class="form-select bg-light border-0">
                                                    <option value="TOUS">Tous</option>
                                                    <option value="PATIENT">Patients</option>
                                                    <option value="MEDECIN">Médecins</option>
                                                    <option value="SECRETAIRE">Secrétaires</option>
                                                </select>
                                            </div>
                                        </div>
                                        <?php if ($alertesHasSecteurId && $hasSecteurs): ?>
                                            <div class="mb-3">
                                                <label class="form-label fw-semibold">Secteur <span class="text-muted fw-normal">(optionnel)</span></label>
                                                <select name="secteur_id" class="form-select bg-light border-0">
                                                    <option value="0">Tout l'hôpital</option>
                                                    <?php foreach ($secteurs as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['nom']) ?></option><?php endforeach; ?>
                                                </select>
                                            </div>
                                        <?php endif; ?>
                                        <button class="btn btn-danger rounded-pill px-4 w-100"><i class="bi bi-broadcast me-1"></i>Diffuser l'alerte</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="col-lg-7">
                            <div class="glass-soft p-4 mb-4">
                                <h5 class="fw-bold brand-text mb-3">Actualités actives</h5>
                                <?php foreach ($annonces as $a): ?>
                                    <div class="news-card <?= e($a['type'] ?? '') ?> bg-white bg-opacity-75 rounded-4 p-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <div class="d-flex flex-wrap gap-2 mb-1">
                                                    <span class="badge bg-primary-subtle text-primary rounded-pill"><?= e($a['type'] ?? 'ANNONCE') ?></span>
                                                    <span class="badge bg-light text-dark border rounded-pill"><?= e($a['audience'] ?? 'TOUS') ?></span>
                                                </div>
                                                <h6 class="fw-bold brand-text mb-1"><?= e($a['titre'] ?? '') ?></h6>
                                                <p class="text-muted small mb-1"><?= e($a['message'] ?? '') ?></p>
                                                <small class="text-muted"><?= !empty($a['date_creation']) ? e(date('d/m/Y H:i', strtotime($a['date_creation']))) : '' ?></small>
                                            </div>
                                            <?php if ($annoncesHasActive): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="deactivate_annonce">
                                                    <input type="hidden" name="annonce_id" value="<?= e($a['id']) ?>">
                                                    <button class="btn btn-sm btn-outline-danger rounded-circle" style="width:34px;height:34px;padding:0;"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (empty($annonces)): ?><p class="text-muted mb-0">Aucune actualité active pour cet hôpital.</p><?php endif; ?>
                            </div>

                            <div class="glass-soft p-4">
                                <h5 class="fw-bold brand-text mb-3">Alertes actives</h5>
                                <?php foreach ($alertes as $a): ?>
                                    <div class="news-card <?= e($a['niveau'] ?? '') ?> bg-white bg-opacity-75 rounded-4 p-3 mb-3">
                                        <div class="d-flex justify-content-between align-items-start gap-3">
                                            <div>
                                                <div class="d-flex flex-wrap gap-2 mb-1">
                                                    <span class="badge <?= ($a['niveau'] ?? '') === 'CRITIQUE' ? 'bg-danger' : (($a['niveau'] ?? '') === 'AVERTISSEMENT' ? 'bg-warning text-dark' : 'bg-info text-dark') ?> rounded-pill"><?= e($a['niveau'] ?? 'INFO') ?></span>
                                                    <span class="badge bg-light text-dark border rounded-pill"><?= e($a['audience'] ?? 'TOUS') ?></span>
                                                </div>
                                                <h6 class="fw-bold brand-text mb-1"><?= e($a['titre'] ?? '') ?></h6>
                                                <p class="text-muted small mb-1"><?= e($a['message'] ?? '') ?></p>
                                                <small class="text-muted"><?= !empty($a['date_creation']) ? e(date('d/m/Y H:i', strtotime($a['date_creation']))) : '' ?></small>
                                            </div>
                                            <?php if ($alertesHasActive): ?>
                                                <form method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                                    <input type="hidden" name="action" value="deactivate_alerte">
                                                    <input type="hidden" name="alerte_id" value="<?= e($a['id']) ?>">
                                                    <button class="btn btn-sm btn-outline-danger rounded-circle" style="width:34px;height:34px;padding:0;"><i class="bi bi-x-lg"></i></button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (empty($alertes)): ?><p class="text-muted mb-0">Aucune alerte active pour cet hôpital.</p><?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="tab-pane fade <?= $activeTab === 'sectors' ? 'show active' : '' ?>" id="sectors" role="tabpanel">
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <div class="glass-soft p-4">
                                <h5 class="fw-bold brand-text mb-3"><i class="bi bi-diagram-3 me-2 text-primary"></i>Créer un secteur</h5>
                                <?php if (!$hasSecteurs): ?>
                                    <div class="alert alert-warning rounded-4">
                                        La gestion des secteurs n'est pas encore disponible.
                                    </div>
                                <?php else: ?>
                                    <form method="POST">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="action" value="create_sector">
                                        <div class="mb-3">
                                            <label class="form-label fw-semibold">Nom du secteur</label>
                                            <input type="text" name="nom_secteur" class="form-control bg-light border-0" placeholder="Cardiologie, Neurologie..." required>
                                        </div>
                                        <button class="btn btn-primary rounded-pill px-4 w-100"><i class="bi bi-plus-circle me-1"></i>Créer le secteur</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="glass-soft p-4">
                                <h5 class="fw-bold brand-text mb-3">Secteurs de <?= e($hopitalName) ?></h5>
                                <?php if ($hasSecteurs && !empty($secteurs)): ?>
                                    <div class="row g-3">
                                        <?php foreach ($secteurs as $s): ?>
                                            <div class="col-md-6">
                                                <div class="bg-white bg-opacity-75 rounded-4 p-3 d-flex align-items-center gap-3">
                                                    <div class="staff-avatar" style="background:linear-gradient(135deg,#2dd4bf,#0b3b5f);"><i class="bi bi-diagram-3"></i></div>
                                                    <div>
                                                        <div class="fw-bold brand-text"><?= e($s['nom']) ?></div>
                                                        <small class="text-muted">ID #<?= e($s['id']) ?></small>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php else: ?>
                                    <p class="text-muted mb-0">Aucun secteur créé pour cet hôpital.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </section>
            </div>
        <?php endif; ?>
    </main>

    <?php if (!$blockingError): ?>
        <div class="modal fade" id="modalCreateDoctor" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content glass-soft border-0">
                    <div class="modal-header border-0">
                        <div>
                            <h5 class="modal-title fw-bold brand-text"><i class="bi bi-heart-pulse text-primary me-2"></i>Créer un médecin</h5>
                            <small class="text-muted">Le médecin sera automatiquement rattaché à <?= e($hopitalName) ?>.</small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" action="admin_dashboard.php">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="create_staff">
                            <input type="hidden" name="role" value="MEDECIN">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Nom complet</label>
                                    <input type="text" name="nom" class="form-control bg-light border-0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Email</label>
                                    <input type="email" name="email" class="form-control bg-light border-0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Mot de passe</label>
                                    <input type="password" name="password" class="form-control bg-light border-0" minlength="8" required>
                                </div>
                                <?php if ($hasTelephone): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Téléphone</label>
                                        <input type="text" name="telephone" class="form-control bg-light border-0">
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasPoste): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Poste</label>
                                        <input type="text" name="poste" class="form-control bg-light border-0" placeholder="Chef de service...">
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasUserSecteurId && $hasSecteurs): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Secteur <span class="text-danger">*</span></label>
                                        <select name="secteur_id" class="form-select bg-light border-0" required>
                                            <option value="">Choisir un secteur</option>
                                            <?php foreach ($secteurs as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['nom']) ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasSpecialite): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Spécialité</label>
                                        <input type="text" name="specialite" class="form-control bg-light border-0" placeholder="Cardiologie...">
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasStatutDispo): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Statut médecin initial</label>
                                        <select name="statut_dispo" class="form-select bg-light border-0">
                                            <option value="DISPONIBLE">Disponible</option>
                                            <option value="INDISPONIBLE">Indisponible</option>
                                            <option value="URGENCE">En Urgence</option>
                                        </select>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="alert alert-info mt-4 rounded-4 mb-0">
                                <i class="bi bi-info-circle me-1"></i> L'hôpital est appliqué automatiquement à ce compte.
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-4">
                                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button>
                                <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-check-circle me-1"></i>Créer médecin</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modalCreateSecretary" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content glass-soft border-0">
                    <div class="modal-header border-0">
                        <div>
                            <h5 class="modal-title fw-bold brand-text"><i class="bi bi-person-vcard text-primary me-2"></i>Créer une secrétaire</h5>
                            <small class="text-muted">Le compte secrétariat sera automatiquement rattaché à <?= e($hopitalName) ?>.</small>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <form method="POST" action="admin_dashboard.php">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="create_staff">
                            <input type="hidden" name="role" value="SECRETAIRE">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Nom complet</label>
                                    <input type="text" name="nom" class="form-control bg-light border-0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Email</label>
                                    <input type="email" name="email" class="form-control bg-light border-0" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-semibold">Mot de passe</label>
                                    <input type="password" name="password" class="form-control bg-light border-0" minlength="8" required>
                                </div>
                                <?php if ($hasTelephone): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Téléphone</label>
                                        <input type="text" name="telephone" class="form-control bg-light border-0">
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasPoste): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Poste</label>
                                        <input type="text" name="poste" class="form-control bg-light border-0" placeholder="Secrétariat médical">
                                    </div>
                                <?php endif; ?>
                                <?php if ($hasUserSecteurId && $hasSecteurs): ?>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Secteur <span class="text-danger">*</span></label>
                                        <select name="secteur_id" class="form-select bg-light border-0" required>
                                            <option value="">Choisir un secteur</option>
                                            <?php foreach ($secteurs as $s): ?><option value="<?= e($s['id']) ?>"><?= e($s['nom']) ?></option><?php endforeach; ?>
                                        </select>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="alert alert-info mt-4 rounded-4 mb-0">
                                <i class="bi bi-info-circle me-1"></i> Ce compte aura accès à l'espace secrétariat de son secteur.
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-4">
                                <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button>
                                <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-check-circle me-1"></i>Créer secrétaire</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <?php foreach ($staff as $user): ?>
            <?php $isDoctor = ($user['role'] ?? '') === 'MEDECIN'; ?>
            <div class="modal fade" id="modalEdit<?= e($user['id']) ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content glass-soft border-0">
                        <div class="modal-header border-0">
                            <div>
                                <h5 class="modal-title fw-bold brand-text"><i class="bi bi-pencil-square text-primary me-2"></i>Modifier le compte local</h5>
                                <small class="text-muted">Compte #<?= e($user['id']) ?> — <?= e($hopitalName) ?></small>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body">
                            <form method="POST" action="admin_dashboard.php">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="action" value="update_staff">
                                <input type="hidden" name="user_id" value="<?= e($user['id']) ?>">
                                <div class="row g-3">
                                    <input type="hidden" name="role" value="<?= e($user['role']) ?>">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Rôle</label>
                                        <input type="text" class="form-control bg-light border-0" value="<?= e(role_label($user['role'])) ?>" disabled>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Nom complet</label>
                                        <input type="text" name="nom" class="form-control bg-light border-0" value="<?= e($user['nom'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Email</label>
                                        <input type="email" name="email" class="form-control bg-light border-0" value="<?= e($user['email'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold">Nouveau mot de passe <span class="text-muted fw-normal">(optionnel)</span></label>
                                        <input type="password" name="password" class="form-control bg-light border-0" minlength="8" placeholder="Laisser vide pour conserver">
                                    </div>
                                    <?php if ($hasTelephone): ?>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Téléphone</label>
                                            <input type="text" name="telephone" class="form-control bg-light border-0" value="<?= e($user['telephone'] ?? '') ?>">
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($hasPoste): ?>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Poste</label>
                                            <input type="text" name="poste" class="form-control bg-light border-0" value="<?= e($user['poste'] ?? '') ?>">
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($hasUserSecteurId && $hasSecteurs): ?>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Secteur</label>
                                            <select name="secteur_id" class="form-select bg-light border-0" required>
                                                <option value="">Choisir un secteur</option>
                                                <?php foreach ($secteurs as $s): ?>
                                                    <option value="<?= e($s['id']) ?>" <?= (int)($user['secteur_id'] ?? 0) === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nom']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($isDoctor && $hasSpecialite): ?>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Spécialité</label>
                                            <input type="text" name="specialite" class="form-control bg-light border-0" value="<?= e($user['specialite'] ?? '') ?>">
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($isDoctor && $hasStatutDispo): ?>
                                        <div class="col-md-6">
                                            <label class="form-label fw-semibold">Statut médecin</label>
                                            <select name="statut_dispo" class="form-select bg-light border-0">
                                                <?php $currentStatus = $user['statut_dispo'] ?? 'DISPONIBLE'; ?>
                                                <option value="DISPONIBLE" <?= $currentStatus === 'DISPONIBLE' ? 'selected' : '' ?>>Disponible</option>
                                                <option value="INDISPONIBLE" <?= $currentStatus === 'INDISPONIBLE' ? 'selected' : '' ?>>Indisponible</option>
                                                <option value="URGENCE" <?= $currentStatus === 'URGENCE' ? 'selected' : '' ?>>En Urgence</option>
                                            </select>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="alert alert-warning mt-4 rounded-4 mb-0">
                                    <i class="bi bi-shield-lock-fill me-1"></i> Modification limitée aux comptes de votre hôpital.
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-4">
                                    <button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button>
                                    <button class="btn btn-primary rounded-pill px-4"><i class="bi bi-save me-1"></i>Enregistrer</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        setTimeout(function () {
            document.querySelectorAll('.toast').forEach(function (toastEl) {
                bootstrap.Toast.getOrCreateInstance(toastEl).hide();
            });
        }, 4000);

        if (window.history.replaceState && window.location.search.includes('msg')) {
            const url = new URL(window.location);
            url.searchParams.delete('msg');
            window.history.replaceState({}, '', url.pathname + (url.searchParams.toString() ? '?' + url.searchParams : '') + window.location.hash);
        }

        document.addEventListener('DOMContentLoaded', function () {
            const tabNames = {
                '#staff': 'staff',
                '#patients': 'patients',
                '#news': 'news',
                '#sectors': 'sectors'
            };
            const tabTriggers = document.querySelectorAll('[data-bs-toggle="pill"][data-bs-target]');
            const currentTarget = '#<?= e($activeTab) ?>';

            function syncActive(target) {
                tabTriggers.forEach(function (trigger) {
                    const isActive = trigger.getAttribute('data-bs-target') === target;
                    trigger.classList.toggle('active', isActive);
                    trigger.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
            }

            tabTriggers.forEach(function (trigger) {
                trigger.addEventListener('shown.bs.tab', function (event) {
                    const target = event.target.getAttribute('data-bs-target');
                    syncActive(target);
                    if (window.history.replaceState && tabNames[target]) {
                        const url = new URL(window.location);
                        url.searchParams.set('tab', tabNames[target]);
                        url.searchParams.delete('msg');
                        window.history.replaceState({}, '', url.pathname + '?' + url.searchParams.toString());
                    }
                });
            });

            if (tabNames[currentTarget]) {
                const initialTrigger = document.querySelector('[data-bs-target="' + currentTarget + '"]');
                if (initialTrigger) {
                    bootstrap.Tab.getOrCreateInstance(initialTrigger).show();
                    syncActive(currentTarget);
                }
            }
        });
    </script>
</body>
</html>
