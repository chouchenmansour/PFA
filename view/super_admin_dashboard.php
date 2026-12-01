<?php
// view/super_admin_dashboard.php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';
$cnx = $db;

$currentRole = strtoupper(str_replace([' ', '-'], '_', (string) ($_SESSION['role'] ?? '')));
if (!isset($_SESSION['id']) || !in_array($currentRole, ['SUPER_ADMIN', 'SUPERADMIN'], true)) {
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

function add_column_if_missing(PDO $db, string $table, string $column, string $definition): void
{
    if (!column_exists($db, $table, $column)) {
        $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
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

function redirect_msg(string $msg): void
{
    header('Location: super_admin_dashboard.php?msg=' . urlencode($msg));
    exit();
}

function initials_from_name($name): string
{
    $name = trim((string) $name);
    if ($name === '') return 'SA';
    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    return strtoupper(substr($name, 0, 2));
}

function normalize_hospital_status($status): string
{
    $status = strtolower(trim((string) $status));
    return in_array($status, ['actif', 'inactif'], true) ? $status : 'actif';
}

function hospital_status_label($status): string
{
    return normalize_hospital_status($status) === 'actif' ? 'Actif' : 'Inactif';
}

function hospital_status_style($status): string
{
    return normalize_hospital_status($status) === 'actif'
        ? 'background:rgba(45,212,191,.16);color:#0d9488;'
        : 'background:rgba(100,116,139,.12);color:#64748b;';
}

function ensure_hospital_schema(PDO $db): string
{
    if (table_exists($db, 'hopitaux')) {
        $table = 'hopitaux';
    } elseif (table_exists($db, 'hopital')) {
        $table = 'hopital';
    } else {
        $db->exec("
            CREATE TABLE hopitaux (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(255) NOT NULL,
                gouvernorat VARCHAR(100) NULL,
                adresse TEXT NULL,
                telephone VARCHAR(50) NULL,
                email VARCHAR(255) NULL,
                statut VARCHAR(20) NOT NULL DEFAULT 'actif',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $table = 'hopitaux';
    }

    add_column_if_missing($db, $table, 'nom', 'VARCHAR(255) NOT NULL');
    add_column_if_missing($db, $table, 'gouvernorat', 'VARCHAR(100) NULL');
    add_column_if_missing($db, $table, 'adresse', 'TEXT NULL');
    add_column_if_missing($db, $table, 'telephone', 'VARCHAR(50) NULL');
    add_column_if_missing($db, $table, 'email', 'VARCHAR(255) NULL');
    add_column_if_missing($db, $table, 'statut', "VARCHAR(20) NOT NULL DEFAULT 'actif'");
    add_column_if_missing($db, $table, 'created_at', 'TIMESTAMP DEFAULT CURRENT_TIMESTAMP');

    return $table;
}

function ensure_user_account_columns(PDO $db): void
{
    add_column_if_missing($db, 'utilisateurs', 'hopital_id', 'INT NULL');
    add_column_if_missing($db, 'utilisateurs', 'actif', 'TINYINT(1) NOT NULL DEFAULT 1');
    add_column_if_missing($db, 'utilisateurs', 'deleted_at', 'DATETIME NULL');
    add_column_if_missing($db, 'utilisateurs', 'deleted_by', 'INT NULL');
}

function count_query(PDO $db, string $sql, array $params = []): int
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function hospital_dependency_count(PDO $db, int $hospitalId): int
{
    $total = 0;

    if (table_exists($db, 'utilisateurs') && column_exists($db, 'utilisateurs', 'hopital_id')) {
        $total += count_query($db, "SELECT COUNT(*) FROM utilisateurs WHERE hopital_id = :hid", [':hid' => $hospitalId]);
    }

    if (table_exists($db, 'rendez_vous')) {
        if (column_exists($db, 'rendez_vous', 'hopital_id')) {
            $total += count_query($db, "SELECT COUNT(*) FROM rendez_vous WHERE hopital_id = :hid", [':hid' => $hospitalId]);
        } elseif (table_exists($db, 'utilisateurs') && column_exists($db, 'utilisateurs', 'hopital_id')) {
            $total += count_query($db, "
                SELECT COUNT(*)
                FROM rendez_vous r
                JOIN utilisateurs m ON m.id = r.medecin_id
                WHERE m.hopital_id = :hid
            ", [':hid' => $hospitalId]);
        }
    }

    if (table_exists($db, 'alertes') && column_exists($db, 'alertes', 'hopital_id')) {
        $total += count_query($db, "SELECT COUNT(*) FROM alertes WHERE hopital_id = :hid", [':hid' => $hospitalId]);
    }

    foreach (['disponibilites_medecins', 'disponibilites'] as $availabilityTable) {
        if (table_exists($db, $availabilityTable) && column_exists($db, $availabilityTable, 'hopital_id')) {
            $total += count_query($db, "SELECT COUNT(*) FROM `$availabilityTable` WHERE hopital_id = :hid", [':hid' => $hospitalId]);
        }
    }

    return $total;
}

function hospital_exists(PDO $db, string $hospitalTable, int $hospitalId): bool
{
    $stmt = $db->prepare("SELECT id FROM `$hospitalTable` WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $hospitalId]);
    return (bool) $stmt->fetchColumn();
}

$superAdminId = (int) $_SESSION['id'];
$superAdminName = $_SESSION['nom'] ?? 'Super Admin';
$superAdminInitials = initials_from_name($superAdminName);
$msg = $_GET['msg'] ?? '';
$blockingError = '';

try {
    $hospitalTable = ensure_hospital_schema($cnx);
    ensure_user_account_columns($cnx);
} catch (Throwable $e) {
    $blockingError = "Cet espace doit être finalisé avant utilisation.";
    $hospitalTable = table_exists($cnx, 'hopitaux') ? 'hopitaux' : 'hopital';
}

$passwordColumn = first_existing_column($cnx, 'utilisateurs', ['mot_de_passe', 'password', 'motdepasse']);
$hasTelephone = column_exists($cnx, 'utilisateurs', 'telephone');
$hasPoste = column_exists($cnx, 'utilisateurs', 'poste');
$hasActif = column_exists($cnx, 'utilisateurs', 'actif');
$hasDeletedAt = column_exists($cnx, 'utilisateurs', 'deleted_at');
$hasDeletedBy = column_exists($cnx, 'utilisateurs', 'deleted_by');

if (!$passwordColumn) {
    $blockingError = "Aucune colonne de mot de passe reconnue dans utilisateurs. Colonnes acceptées : mot_de_passe, password ou motdepasse.";
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

if (!$blockingError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrfToken, $_POST['csrf_token'] ?? '')) {
        redirect_msg('csrf');
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'create_hospital') {
            $nom = trim($_POST['nom'] ?? '');
            $gouvernorat = trim($_POST['gouvernorat'] ?? '');
            $adresse = trim($_POST['adresse'] ?? '');
            $telephone = trim($_POST['telephone'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $statut = normalize_hospital_status($_POST['statut'] ?? 'actif');

            if ($nom === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                redirect_msg('invalid');
            }

            $stmt = $cnx->prepare("
                INSERT INTO `$hospitalTable` (nom, gouvernorat, adresse, telephone, email, statut)
                VALUES (:nom, :gouvernorat, :adresse, :telephone, :email, :statut)
            ");
            $stmt->execute([
                ':nom' => $nom,
                ':gouvernorat' => $gouvernorat,
                ':adresse' => $adresse,
                ':telephone' => $telephone,
                ':email' => $email,
                ':statut' => $statut,
            ]);
            redirect_msg('hospital_created');
        }

        if ($action === 'update_hospital') {
            $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
            $nom = trim($_POST['nom'] ?? '');
            $gouvernorat = trim($_POST['gouvernorat'] ?? '');
            $adresse = trim($_POST['adresse'] ?? '');
            $telephone = trim($_POST['telephone'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $statut = normalize_hospital_status($_POST['statut'] ?? 'actif');

            if ($hospitalId <= 0 || $nom === '' || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
                redirect_msg('invalid');
            }
            if (!hospital_exists($cnx, $hospitalTable, $hospitalId)) {
                redirect_msg('not_found');
            }

            $stmt = $cnx->prepare("
                UPDATE `$hospitalTable`
                SET nom = :nom,
                    gouvernorat = :gouvernorat,
                    adresse = :adresse,
                    telephone = :telephone,
                    email = :email,
                    statut = :statut
                WHERE id = :id
            ");
            $stmt->execute([
                ':nom' => $nom,
                ':gouvernorat' => $gouvernorat,
                ':adresse' => $adresse,
                ':telephone' => $telephone,
                ':email' => $email,
                ':statut' => $statut,
                ':id' => $hospitalId,
            ]);
            redirect_msg('hospital_updated');
        }

        if ($action === 'delete_hospital') {
            $hospitalId = (int) ($_POST['hospital_id'] ?? 0);
            if ($hospitalId <= 0 || !hospital_exists($cnx, $hospitalTable, $hospitalId)) {
                redirect_msg('not_found');
            }

            if (hospital_dependency_count($cnx, $hospitalId) > 0) {
                redirect_msg('hospital_delete_blocked');
            }

            $stmt = $cnx->prepare("DELETE FROM `$hospitalTable` WHERE id = :id");
            $stmt->execute([':id' => $hospitalId]);
            redirect_msg('hospital_deleted');
        }

        if ($action === 'create_local_admin') {
            $nom = trim($_POST['nom'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $hospitalId = (int) ($_POST['hopital_id'] ?? 0);
            $telephone = trim($_POST['telephone'] ?? '');
            $poste = trim($_POST['poste'] ?? '');

            if ($nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || !hospital_exists($cnx, $hospitalTable, $hospitalId)) {
                redirect_msg('invalid');
            }

            $stmtEmail = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email LIMIT 1");
            $stmtEmail->execute([':email' => $email]);
            if ($stmtEmail->fetchColumn()) {
                redirect_msg('email_exists');
            }

            $data = [
                'nom' => $nom,
                'email' => $email,
                $passwordColumn => password_hash($password, PASSWORD_DEFAULT),
                'role' => 'ADMIN',
                'hopital_id' => $hospitalId,
                'actif' => 1,
            ];
            if ($hasTelephone) $data['telephone'] = $telephone;
            if ($hasPoste) $data['poste'] = $poste;

            $cols = array_keys($data);
            $stmt = $cnx->prepare("INSERT INTO utilisateurs (`" . implode('`, `', $cols) . "`) VALUES (:" . implode(', :', $cols) . ")");
            $stmt->execute($data);
            redirect_msg('local_admin_created');
        }

        if ($action === 'update_local_admin') {
            $adminId = (int) ($_POST['admin_id'] ?? 0);
            $nom = trim($_POST['nom'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $hospitalId = (int) ($_POST['hopital_id'] ?? 0);
            $telephone = trim($_POST['telephone'] ?? '');
            $poste = trim($_POST['poste'] ?? '');
            $actif = isset($_POST['actif']) ? (int) $_POST['actif'] : 1;

            if ($adminId <= 0 || $nom === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || !hospital_exists($cnx, $hospitalTable, $hospitalId)) {
                redirect_msg('invalid');
            }
            if ($password !== '' && strlen($password) < 8) {
                redirect_msg('password_short');
            }

            $stmtTarget = $cnx->prepare("SELECT id FROM utilisateurs WHERE id = :id AND role = 'ADMIN' LIMIT 1");
            $stmtTarget->execute([':id' => $adminId]);
            if (!$stmtTarget->fetchColumn()) {
                redirect_msg('forbidden');
            }

            $stmtEmail = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id <> :id LIMIT 1");
            $stmtEmail->execute([':email' => $email, ':id' => $adminId]);
            if ($stmtEmail->fetchColumn()) {
                redirect_msg('email_exists');
            }

            $data = [
                'nom' => $nom,
                'email' => $email,
                'hopital_id' => $hospitalId,
                'actif' => $actif ? 1 : 0,
            ];
            if ($password !== '') $data[$passwordColumn] = password_hash($password, PASSWORD_DEFAULT);
            if ($hasTelephone) $data['telephone'] = $telephone;
            if ($hasPoste) $data['poste'] = $poste;

            $sets = [];
            foreach (array_keys($data) as $column) {
                $sets[] = "`$column` = :$column";
            }
            $data['target_id'] = $adminId;

            $stmt = $cnx->prepare("UPDATE utilisateurs SET " . implode(', ', $sets) . " WHERE id = :target_id AND role = 'ADMIN'");
            $stmt->execute($data);
            redirect_msg('local_admin_updated');
        }

        if ($action === 'update_patient_support') {
            $patientId = (int) ($_POST['patient_id'] ?? 0);
            $email = strtolower(trim($_POST['email'] ?? ''));
            $telephone = trim($_POST['telephone'] ?? '');
            $actif = isset($_POST['actif']) ? (int) $_POST['actif'] : 1;

            if ($patientId <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                redirect_msg('invalid');
            }

            $stmtTarget = $cnx->prepare("SELECT id FROM utilisateurs WHERE id = :id AND role = 'PATIENT' LIMIT 1");
            $stmtTarget->execute([':id' => $patientId]);
            if (!$stmtTarget->fetchColumn()) {
                redirect_msg('forbidden');
            }

            $stmtEmail = $cnx->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id <> :id LIMIT 1");
            $stmtEmail->execute([':email' => $email, ':id' => $patientId]);
            if ($stmtEmail->fetchColumn()) {
                redirect_msg('email_exists');
            }

            $data = ['email' => $email, 'actif' => $actif ? 1 : 0];
            if ($hasTelephone) $data['telephone'] = $telephone;
            if ($hasDeletedAt) $data['deleted_at'] = $actif ? null : date('Y-m-d H:i:s');
            if ($hasDeletedBy) $data['deleted_by'] = $actif ? null : $superAdminId;

            $sets = [];
            foreach (array_keys($data) as $column) {
                $sets[] = "`$column` = :$column";
            }
            $data['target_id'] = $patientId;

            $stmt = $cnx->prepare("UPDATE utilisateurs SET " . implode(', ', $sets) . " WHERE id = :target_id AND role = 'PATIENT'");
            $stmt->execute($data);
            redirect_msg('patient_updated');
        }

        if ($action === 'deactivate_patient' || $action === 'activate_patient') {
            $patientId = (int) ($_POST['patient_id'] ?? 0);
            if ($patientId <= 0) redirect_msg('invalid');

            $active = $action === 'activate_patient' ? 1 : 0;
            $sql = "UPDATE utilisateurs SET actif = :actif";
            $params = [':actif' => $active, ':id' => $patientId];
            if ($hasDeletedAt) {
                $sql .= ", deleted_at = :deleted_at";
                $params[':deleted_at'] = $active ? null : date('Y-m-d H:i:s');
            }
            if ($hasDeletedBy) {
                $sql .= ", deleted_by = :deleted_by";
                $params[':deleted_by'] = $active ? null : $superAdminId;
            }
            $sql .= " WHERE id = :id AND role = 'PATIENT'";
            $stmt = $cnx->prepare($sql);
            $stmt->execute($params);
            redirect_msg($active ? 'patient_activated' : 'patient_deactivated');
        }

        if ($action === 'anonymize_patient') {
            $patientId = (int) ($_POST['patient_id'] ?? 0);
            if ($patientId <= 0) redirect_msg('invalid');

            $anonEmail = 'patient_' . $patientId . '_anonyme@sahtek.local';
            $sql = "UPDATE utilisateurs SET nom = :nom, email = :email, actif = 0";
            $params = [
                ':nom' => 'Patient anonymisé #' . $patientId,
                ':email' => $anonEmail,
                ':id' => $patientId,
            ];
            if ($hasTelephone) {
                $sql .= ", telephone = NULL";
            }
            if ($hasDeletedAt) {
                $sql .= ", deleted_at = :deleted_at";
                $params[':deleted_at'] = date('Y-m-d H:i:s');
            }
            if ($hasDeletedBy) {
                $sql .= ", deleted_by = :deleted_by";
                $params[':deleted_by'] = $superAdminId;
            }
            $sql .= " WHERE id = :id AND role = 'PATIENT'";
            $stmt = $cnx->prepare($sql);
            $stmt->execute($params);
            redirect_msg('patient_anonymized');
        }
    } catch (PDOException $e) {
        redirect_msg('error');
    }
}

$hospitals = [];
$localAdmins = [];
$patients = [];
$stats = [
    'hospitals' => 0,
    'hospitals_active' => 0,
    'users' => 0,
    'super_admins' => 0,
    'local_admins' => 0,
    'doctors' => 0,
    'secretaries' => 0,
    'patients' => 0,
    'patients_active' => 0,
    'appointments' => 0,
    'pending_appointments' => 0,
    'alerts_active' => 0,
];

if (!$blockingError) {
    $hospitals = $cnx->query("SELECT id, nom, gouvernorat, adresse, telephone, email, statut, created_at FROM `$hospitalTable` ORDER BY nom ASC")->fetchAll(PDO::FETCH_ASSOC);

    $stats['hospitals'] = count($hospitals);
    $stats['hospitals_active'] = count(array_filter($hospitals, fn($h) => normalize_hospital_status($h['statut'] ?? '') === 'actif'));
    $stats['users'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs");
    $stats['super_admins'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role IN ('SUPER_ADMIN', 'SUPERADMIN')");
    $stats['local_admins'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role = 'ADMIN'");
    $stats['doctors'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role = 'MEDECIN'");
    $stats['secretaries'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role = 'SECRETAIRE'");
    $stats['patients'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role = 'PATIENT'");
    $stats['patients_active'] = count_query($cnx, "SELECT COUNT(*) FROM utilisateurs WHERE role = 'PATIENT' AND actif = 1");

    if (table_exists($cnx, 'rendez_vous')) {
        $stats['appointments'] = count_query($cnx, "SELECT COUNT(*) FROM rendez_vous");
        $stats['pending_appointments'] = count_query($cnx, "SELECT COUNT(*) FROM rendez_vous WHERE UPPER(statut) IN ('EN_ATTENTE', 'PENDING')");
    }
    if (table_exists($cnx, 'alertes')) {
        if (column_exists($cnx, 'alertes', 'active')) {
            $stats['alerts_active'] = count_query($cnx, "SELECT COUNT(*) FROM alertes WHERE active = 1");
        } else {
            $stats['alerts_active'] = count_query($cnx, "SELECT COUNT(*) FROM alertes");
        }
    }

    $adminSelect = "a.id, a.nom, a.email, a.hopital_id, a.actif";
    if ($hasTelephone) $adminSelect .= ", a.telephone";
    if ($hasPoste) $adminSelect .= ", a.poste";
    $stmtAdmins = $cnx->query("
        SELECT $adminSelect, h.nom AS hopital_nom
        FROM utilisateurs a
        LEFT JOIN `$hospitalTable` h ON h.id = a.hopital_id
        WHERE a.role = 'ADMIN'
        ORDER BY a.actif DESC, h.nom ASC, a.nom ASC
    ");
    $localAdmins = $stmtAdmins->fetchAll(PDO::FETCH_ASSOC);

    $patientSearch = trim($_GET['patient_search'] ?? '');
    $patientWhere = "WHERE p.role = 'PATIENT'";
    $patientParams = [];
    if ($patientSearch !== '') {
        $parts = ["p.nom LIKE :q", "p.email LIKE :q"];
        if ($hasTelephone) $parts[] = "p.telephone LIKE :q";
        $patientWhere .= " AND (" . implode(' OR ', $parts) . ")";
        $patientParams[':q'] = '%' . $patientSearch . '%';
    }

    $phoneSelect = $hasTelephone ? "p.telephone" : "NULL AS telephone";
    $phoneGroup = $hasTelephone ? ", p.telephone" : "";

    if (table_exists($cnx, 'rendez_vous')) {
        $stmtPatients = $cnx->prepare("
            SELECT
                p.id,
                p.nom,
                p.email,
                $phoneSelect,
                p.actif,
                p.deleted_at,
                COUNT(r.id) AS total_rdv,
                MAX(CONCAT(r.date, ' ', r.heure_debut)) AS dernier_rdv
            FROM utilisateurs p
            LEFT JOIN rendez_vous r ON r.patient_id = p.id
            $patientWhere
            GROUP BY p.id, p.nom, p.email $phoneGroup, p.actif, p.deleted_at
            ORDER BY p.actif DESC, p.nom ASC
            LIMIT 100
        ");
    } else {
        $stmtPatients = $cnx->prepare("
            SELECT
                p.id,
                p.nom,
                p.email,
                $phoneSelect,
                p.actif,
                p.deleted_at,
                0 AS total_rdv,
                NULL AS dernier_rdv
            FROM utilisateurs p
            $patientWhere
            ORDER BY p.actif DESC, p.nom ASC
            LIMIT 100
        ");
    }
    $stmtPatients->execute($patientParams);
    $patients = $stmtPatients->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root { --navy:#0b3b5f; --mint:#2dd4bf; --orange:#f59e0b; --red:#dc2626; }
        body { min-height:100vh; background:linear-gradient(135deg,#e8f8f5 0%,#f0f7ff 50%,#fef9ee 100%); overflow-x:hidden; }
        .brand-text { color:var(--navy); }
        .glass-card { background:rgba(255,255,255,.68); backdrop-filter:blur(18px); -webkit-backdrop-filter:blur(18px); border:1px solid rgba(255,255,255,.82); border-radius:22px; box-shadow:0 12px 40px rgba(11,59,95,.06); }
        .scope-pill { display:inline-flex; align-items:center; gap:.45rem; border-radius:999px; padding:.46rem .82rem; background:rgba(45,212,191,.14); color:#0f766e; border:1px solid rgba(45,212,191,.24); font-size:.78rem; font-weight:700; }
        .stat-icon { width:58px; height:58px; border-radius:20px; display:flex; align-items:center; justify-content:center; font-size:1.45rem; margin:0 auto .75rem; }
        .action-card { transition:transform .22s ease, box-shadow .22s ease; }
        .action-card:hover { transform:translateY(-3px); box-shadow:0 18px 44px rgba(11,59,95,.09); }
        .item-avatar { width:44px; height:44px; min-width:44px; border-radius:16px; display:flex; align-items:center; justify-content:center; color:white; font-weight:800; letter-spacing:.04em; }
        .table > :not(caption) > * > * { background:transparent; }
        .local-row { border-bottom:1px solid rgba(11,59,95,.06); }
        .local-row:hover { background:rgba(255,255,255,.42); }
        .modal-content.glass-card { background:rgba(255,255,255,.92); backdrop-filter:blur(22px); -webkit-backdrop-filter:blur(22px); border-radius:24px; }
        .form-control,.form-select { border-radius:14px; }
        .btn-primary { background:linear-gradient(135deg,#0b3b5f,#2dd4bf); color:white; border:none; box-shadow:0 12px 24px rgba(11,59,95,.14); }
        .btn-outline-primary { color:#0b3b5f; border-color:rgba(45,212,191,.50); background:rgba(255,255,255,.42); }
        .btn-outline-primary:hover { color:#0b3b5f; background:rgba(45,212,191,.16); border-color:#2dd4bf; }
        .readonly-warning { border-left:4px solid var(--orange); background:rgba(245,158,11,.12); color:#92400e; }
        .danger-note { border-left:4px solid var(--red); background:rgba(220,38,38,.08); color:#991b1b; }
        .sidebar-logout { color:#dc2626!important; border-radius:14px; transition:all .22s ease; }
        .sidebar-logout:hover { background:rgba(220,38,38,.08); transform:translateX(4px); }
    </style>
</head>
<body>
    <div class="sahtek-transition" aria-hidden="true"><div class="glass-slash light-green"></div><div class="glass-slash dark-green"></div></div>
    <div class="bg-blobs" aria-hidden="true"><div class="blob blob-1"></div><div class="blob blob-2"></div><div class="blob blob-3"></div></div>

    <nav class="sidebar glass-panel shadow-sm">
        <a href="super_admin_dashboard.php" class="sidebar-brand fw-bold fs-4 text-decoration-none px-4 mb-4 brand-text d-flex align-items-center gap-2"><i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek</a>
        <div class="sidebar-profile">
            <div class="profile-circle" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);color:white;"><?= e($superAdminInitials) ?></div>
            <div><h6 class="mb-0 fw-bold brand-text" style="font-size:.9rem;"><?= e($superAdminName) ?></h6><small class="text-muted" style="font-size:.75rem;">Super Admin</small></div>
        </div>
        <div class="nav flex-column flex-grow-1">
            <?php if (!$blockingError): ?>
                <a class="nav-link active" href="#tab-hospitals" data-bs-toggle="tab"><i class="bi bi-hospital"></i> Hôpitaux</a>
                <a class="nav-link" href="#tab-admins" data-bs-toggle="tab"><i class="bi bi-shield-check"></i> Admins locaux</a>
                <a class="nav-link" href="#tab-patients" data-bs-toggle="tab"><i class="bi bi-person-lock"></i> Patients</a>
            <?php endif; ?>
        </div>
        <div class="nav flex-column mt-auto px-3"><hr class="text-muted opacity-25"><a class="nav-link sidebar-logout" href="logout.php"><i class="bi bi-box-arrow-right"></i> Déconnexion</a></div>
    </nav>

    <header class="dashboard-header glass-panel shadow-sm">
        <div><h4 class="mb-0 fw-bold brand-text">Super Admin Dashboard</h4><small class="text-muted">Gestion globale de la plateforme Sahtek</small></div>
        <?php if (!$blockingError): ?><div class="d-flex gap-2"><button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalCreateHospital"><i class="bi bi-hospital me-1"></i>Nouvel hôpital</button><button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalCreateAdmin"><i class="bi bi-shield-plus me-1"></i>Admin local</button></div><?php endif; ?>
    </header>

    <main class="main-content">
        <div class="toast-container position-fixed top-0 end-0 p-3" style="z-index:9999;">
            <?php
                $messages = [
                    'hospital_created' => ['success', 'Hôpital créé.'],
                    'hospital_updated' => ['success', 'Hôpital mis à jour.'],
                    'hospital_deleted' => ['success', 'Hôpital supprimé.'],
                    'hospital_delete_blocked' => ['warning', 'Suppression bloquée : cet hôpital contient encore des utilisateurs, rendez-vous, alertes ou disponibilités.'],
                    'local_admin_created' => ['success', 'Admin local créé et assigné.'],
                    'local_admin_updated' => ['success', 'Admin local mis à jour.'],
                    'patient_updated' => ['success', 'Compte patient mis à jour.'],
                    'patient_deactivated' => ['warning', 'Compte patient désactivé.'],
                    'patient_activated' => ['success', 'Compte patient réactivé.'],
                    'patient_anonymized' => ['warning', 'Compte patient anonymisé et désactivé.'],
                    'email_exists' => ['warning', 'Cet email existe déjà.'],
                    'password_short' => ['danger', 'Le mot de passe doit contenir au moins 8 caractères.'],
                    'invalid' => ['danger', 'Données invalides.'],
                    'not_found' => ['danger', 'Élément introuvable.'],
                    'forbidden' => ['danger', 'Action refusée.'],
                    'csrf' => ['danger', 'Session expirée. Rechargez la page.'],
                    'error' => ['danger', 'Une erreur est survenue.'],
                ];
            ?>
            <?php if (isset($messages[$msg])): ?>
                <div class="toast text-bg-<?= e($messages[$msg][0]) ?> border-0 show align-items-center"><div class="d-flex"><div class="toast-body"><i class="bi bi-info-circle me-2"></i><?= e($messages[$msg][1]) ?></div><button class="btn-close <?= $messages[$msg][0] === 'warning' ? '' : 'btn-close-white' ?> me-2 m-auto" data-bs-dismiss="toast"></button></div></div>
            <?php endif; ?>
        </div>

        <?php if ($blockingError): ?>
            <div class="glass-card p-4 danger-note"><h5 class="fw-bold mb-2"><i class="bi bi-exclamation-triangle me-2"></i>Espace indisponible</h5><p class="mb-0">Cet espace doit être finalisé avant utilisation. Contactez l'administrateur technique.</p></div>
        <?php else: ?>
            <section class="glass-card p-4 mb-4" style="background:linear-gradient(135deg,rgba(255,255,255,.86),rgba(237,233,254,.50));">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3"><div><span class="scope-pill mb-3"><i class="bi bi-stars"></i>Supervision globale</span><h1 class="fw-bold brand-text mb-2" style="font-size:clamp(2rem,4vw,3rem);">Plateforme Sahtek</h1><p class="text-muted fs-5 mb-0">Création des hôpitaux, assignation des admins locaux et gestion des comptes patients.</p></div><div class="glass-card p-3" style="background:rgba(255,255,255,.58);min-width:260px;"><div class="d-flex align-items-center gap-3"><div class="stat-icon mb-0" style="background:rgba(45,212,191,.14);color:#0f766e;"><i class="bi bi-hospital"></i></div><div><small class="text-muted fw-semibold">Réseau</small><div class="fw-bold brand-text">Hôpitaux publics</div><small class="text-muted"><?= e($stats['hospitals']) ?> hôpitaux</small></div></div></div></div>
            </section>

            <section class="row g-4 mb-4">
                <div class="col-md-3"><div class="glass-card action-card p-4 text-center h-100"><div class="stat-icon" style="background:rgba(45,212,191,.14);color:#0f766e;"><i class="bi bi-hospital-fill"></i></div><h2 class="fw-bold mb-0" style="color:#0f766e;"><?= e($stats['hospitals']) ?></h2><p class="text-muted mb-0 fw-medium">Hôpitaux</p></div></div>
                <div class="col-md-3"><div class="glass-card action-card p-4 text-center h-100"><div class="stat-icon" style="background:rgba(11,59,95,.09);color:var(--navy);"><i class="bi bi-people-fill"></i></div><h2 class="fw-bold brand-text mb-0"><?= e($stats['users']) ?></h2><p class="text-muted mb-0 fw-medium">Utilisateurs</p></div></div>
                <div class="col-md-3"><div class="glass-card action-card p-4 text-center h-100"><div class="stat-icon" style="background:rgba(45,212,191,.15);color:#0d9488;"><i class="bi bi-calendar-check-fill"></i></div><h2 class="fw-bold mb-0" style="color:var(--mint);"><?= e($stats['appointments']) ?></h2><p class="text-muted mb-0 fw-medium">Rendez-vous</p></div></div>
                <div class="col-md-3"><div class="glass-card action-card p-4 text-center h-100"><div class="stat-icon" style="background:rgba(245,158,11,.15);color:#d97706;"><i class="bi bi-hourglass-split"></i></div><h2 class="fw-bold mb-0" style="color:var(--orange);"><?= e($stats['pending_appointments']) ?></h2><p class="text-muted mb-0 fw-medium">RDV en attente</p></div></div>
            </section>

            <section class="row g-4 mb-4">
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['hospitals_active']) ?></strong><br><small class="text-muted">Hôpitaux actifs</small></div></div>
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['local_admins']) ?></strong><br><small class="text-muted">Admins locaux</small></div></div>
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['doctors']) ?></strong><br><small class="text-muted">Médecins</small></div></div>
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['secretaries']) ?></strong><br><small class="text-muted">Secrétaires</small></div></div>
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['patients_active']) ?>/<?= e($stats['patients']) ?></strong><br><small class="text-muted">Patients actifs</small></div></div>
                <div class="col-md-2"><div class="glass-card p-3 text-center"><strong><?= e($stats['alerts_active']) ?></strong><br><small class="text-muted">Alertes actives</small></div></div>
            </section>

            <div class="tab-content">
                <section class="tab-pane fade show active" id="tab-hospitals">
                    <div class="d-flex justify-content-between align-items-end mb-3"><div><h2 class="fw-bold brand-text mb-1">Hôpitaux</h2><p class="text-muted mb-0">Ajoutez, modifiez ou désactivez les hôpitaux du réseau.</p></div><button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalCreateHospital"><i class="bi bi-plus-lg me-1"></i>Ajouter</button></div>
                    <div class="glass-card p-4"><div class="table-responsive"><table class="table table-borderless table-hover align-middle mb-0"><thead style="border-bottom:2px solid rgba(11,59,95,.06);"><tr><th>ID</th><th>Hôpital</th><th>Gouvernorat</th><th>Contact</th><th>Statut</th><th>Créé</th><th class="text-end">Actions</th></tr></thead><tbody>
                        <?php foreach ($hospitals as $hospital): ?>
                            <tr class="local-row"><td class="py-4"><span class="text-secondary fw-semibold">#<?= e($hospital['id']) ?></span></td><td class="py-4"><div class="d-flex align-items-center gap-3"><div class="item-avatar" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);"><i class="bi bi-hospital"></i></div><div><span class="fw-bold brand-text"><?= e($hospital['nom']) ?></span><br><small class="text-muted"><?= e($hospital['adresse'] ?: 'Adresse non renseignée') ?></small></div></div></td><td class="text-muted py-4"><?= e($hospital['gouvernorat'] ?: '—') ?></td><td class="text-muted py-4"><?= e($hospital['telephone'] ?: '—') ?><br><small><?= e($hospital['email'] ?: '') ?></small></td><td class="py-4"><span class="badge rounded-pill px-3 py-2" style="<?= e(hospital_status_style($hospital['statut'])) ?>"><?= e(hospital_status_label($hospital['statut'])) ?></span></td><td class="text-muted py-4"><?= !empty($hospital['created_at']) ? e(date('d/m/Y', strtotime($hospital['created_at']))) : '—' ?></td><td class="text-end py-4"><button class="btn btn-sm btn-outline-primary rounded-circle me-1" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalEditHospital<?= e($hospital['id']) ?>"><i class="bi bi-pencil-square"></i></button><button class="btn btn-sm btn-outline-danger rounded-circle" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalDeleteHospital<?= e($hospital['id']) ?>"><i class="bi bi-trash"></i></button></td></tr>
                        <?php endforeach; ?>
                        <?php if (empty($hospitals)): ?><tr><td colspan="7" class="text-center py-5 text-muted">Aucun hôpital créé.</td></tr><?php endif; ?>
                    </tbody></table></div></div>
                </section>

                <section class="tab-pane fade" id="tab-admins">
                    <div class="d-flex justify-content-between align-items-end mb-3"><div><h2 class="fw-bold brand-text mb-1">Admins locaux</h2><p class="text-muted mb-0">Créez et assignez les comptes responsables de chaque hôpital.</p></div><button class="btn btn-primary rounded-pill px-4" data-bs-toggle="modal" data-bs-target="#modalCreateAdmin"><i class="bi bi-shield-plus me-1"></i>Ajouter admin</button></div>
                    <div class="glass-card p-4"><div class="table-responsive"><table class="table table-borderless table-hover align-middle mb-0"><thead style="border-bottom:2px solid rgba(11,59,95,.06);"><tr><th>ID</th><th>Admin</th><th>Email</th><th>Hôpital</th><th>Statut</th><th class="text-end">Modifier</th></tr></thead><tbody>
                        <?php foreach ($localAdmins as $admin): ?>
                            <tr class="local-row"><td class="py-4"><span class="text-secondary fw-semibold">#<?= e($admin['id']) ?></span></td><td class="py-4"><div class="d-flex align-items-center gap-3"><div class="item-avatar" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);"><?= e(initials_from_name($admin['nom'])) ?></div><span class="fw-bold brand-text"><?= e($admin['nom']) ?></span></div></td><td class="text-muted py-4"><?= e($admin['email']) ?></td><td class="py-4"><span class="badge rounded-pill px-3 py-2 bg-light text-dark border"><?= e($admin['hopital_nom'] ?: 'Non assigné') ?></span></td><td class="py-4"><?php if ((int)$admin['actif'] === 1): ?><span class="badge rounded-pill px-3 py-2" style="background:rgba(45,212,191,.16);color:#0d9488;">Actif</span><?php else: ?><span class="badge rounded-pill px-3 py-2" style="background:rgba(100,116,139,.12);color:#64748b;">Inactif</span><?php endif; ?></td><td class="text-end py-4"><button class="btn btn-sm btn-outline-primary rounded-circle" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalEditAdmin<?= e($admin['id']) ?>"><i class="bi bi-pencil-square"></i></button></td></tr>
                        <?php endforeach; ?>
                        <?php if (empty($localAdmins)): ?><tr><td colspan="6" class="text-center py-5 text-muted">Aucun admin local créé.</td></tr><?php endif; ?>
                    </tbody></table></div></div>
                </section>

                <section class="tab-pane fade" id="tab-patients">
                    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-3"><div><h2 class="fw-bold brand-text mb-1">Patients</h2><p class="text-muted mb-0">Consultez les comptes patients et ajustez uniquement les informations nécessaires.</p></div><form method="GET" class="d-flex gap-2" style="max-width:460px;width:100%;"><input type="hidden" name="tab" value="patients"><input type="text" class="form-control rounded-pill" name="patient_search" placeholder="Rechercher patient..." value="<?= e($_GET['patient_search'] ?? '') ?>"><button class="btn btn-primary rounded-pill px-4" type="submit"><i class="bi bi-search"></i></button></form></div>
                    <div class="alert readonly-warning rounded-4 p-3 mb-3"><i class="bi bi-shield-lock-fill me-1"></i>Seules les coordonnées et le statut du compte peuvent être ajustés depuis cet espace.</div>
                    <div class="glass-card p-4"><div class="table-responsive"><table class="table table-borderless table-hover align-middle mb-0"><thead style="border-bottom:2px solid rgba(11,59,95,.06);"><tr><th>ID</th><th>Patient</th><th>Email</th><th>Téléphone</th><th>RDV</th><th>Statut</th><th class="text-end">Actions</th></tr></thead><tbody>
                        <?php foreach ($patients as $patient): ?>
                            <tr class="local-row"><td class="py-4"><span class="text-secondary fw-semibold">#<?= e($patient['id']) ?></span></td><td class="py-4"><div class="d-flex align-items-center gap-3"><div class="item-avatar" style="background:linear-gradient(135deg,#0b3b5f,#2dd4bf);"><?= e(initials_from_name($patient['nom'])) ?></div><div><span class="fw-bold brand-text"><?= e($patient['nom']) ?></span><?php if (!empty($patient['deleted_at'])): ?><br><small class="text-danger">Désactivé le <?= e(date('d/m/Y', strtotime($patient['deleted_at']))) ?></small><?php endif; ?></div></div></td><td class="text-muted py-4"><?= e($patient['email']) ?></td><td class="text-muted py-4"><?= e($patient['telephone'] ?: '—') ?></td><td class="py-4"><span class="badge rounded-pill px-3 py-2" style="background:rgba(45,212,191,.14);color:#0f766e;"><?= e($patient['total_rdv']) ?></span></td><td class="py-4"><?php if ((int)$patient['actif'] === 1): ?><span class="badge rounded-pill px-3 py-2" style="background:rgba(45,212,191,.16);color:#0d9488;">Actif</span><?php else: ?><span class="badge rounded-pill px-3 py-2" style="background:rgba(220,38,38,.10);color:#dc2626;">Inactif</span><?php endif; ?></td><td class="text-end py-4"><button class="btn btn-sm btn-outline-primary rounded-circle me-1" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalPatient<?= e($patient['id']) ?>"><i class="bi bi-tools"></i></button><button class="btn btn-sm btn-outline-warning rounded-circle" style="width:36px;height:36px;padding:0;" data-bs-toggle="modal" data-bs-target="#modalAnonPatient<?= e($patient['id']) ?>"><i class="bi bi-incognito"></i></button></td></tr>
                        <?php endforeach; ?>
                        <?php if (empty($patients)): ?><tr><td colspan="7" class="text-center py-5 text-muted">Aucun patient trouvé.</td></tr><?php endif; ?>
                    </tbody></table></div></div>
                </section>
            </div>
        <?php endif; ?>
    </main>

    <?php if (!$blockingError): ?>
        <div class="modal fade" id="modalCreateHospital" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><h5 class="modal-title fw-bold brand-text"><i class="bi bi-hospital text-primary me-2"></i>Créer un hôpital</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="create_hospital"><div class="row g-3"><div class="col-md-6"><label class="form-label fw-semibold">Nom</label><input type="text" name="nom" class="form-control bg-light border-0" required></div><div class="col-md-6"><label class="form-label fw-semibold">Gouvernorat</label><input type="text" name="gouvernorat" class="form-control bg-light border-0"></div><div class="col-md-6"><label class="form-label fw-semibold">Téléphone</label><input type="text" name="telephone" class="form-control bg-light border-0"></div><div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" name="email" class="form-control bg-light border-0"></div><div class="col-md-6"><label class="form-label fw-semibold">Statut</label><select name="statut" class="form-select bg-light border-0"><option value="actif">Actif</option><option value="inactif">Inactif</option></select></div><div class="col-12"><label class="form-label fw-semibold">Adresse</label><textarea name="adresse" class="form-control bg-light border-0" rows="2"></textarea></div></div><div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary rounded-pill px-4">Créer</button></div></form></div></div></div></div>

        <div class="modal fade" id="modalCreateAdmin" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><div><h5 class="modal-title fw-bold brand-text"><i class="bi bi-shield-plus text-primary me-2"></i>Créer un admin local</h5><small class="text-muted">Ce compte pourra gérer l'hôpital sélectionné.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="create_local_admin"><div class="row g-3"><div class="col-md-6"><label class="form-label fw-semibold">Hôpital</label><select name="hopital_id" class="form-select bg-light border-0" required><?php foreach ($hospitals as $h): ?><option value="<?= e($h['id']) ?>"><?= e($h['nom']) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label fw-semibold">Nom complet</label><input type="text" name="nom" class="form-control bg-light border-0" required></div><div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" name="email" class="form-control bg-light border-0" required></div><div class="col-md-6"><label class="form-label fw-semibold">Mot de passe</label><input type="password" name="password" class="form-control bg-light border-0" minlength="8" required></div><?php if ($hasTelephone): ?><div class="col-md-6"><label class="form-label fw-semibold">Téléphone</label><input type="text" name="telephone" class="form-control bg-light border-0"></div><?php endif; ?><?php if ($hasPoste): ?><div class="col-md-6"><label class="form-label fw-semibold">Poste</label><input type="text" name="poste" class="form-control bg-light border-0" placeholder="Admin local"></div><?php endif; ?></div><div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary rounded-pill px-4">Créer admin</button></div></form></div></div></div></div>

        <?php foreach ($hospitals as $hospital): ?>
            <div class="modal fade" id="modalEditHospital<?= e($hospital['id']) ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><h5 class="modal-title fw-bold brand-text"><i class="bi bi-pencil-square text-primary me-2"></i>Modifier hôpital</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="update_hospital"><input type="hidden" name="hospital_id" value="<?= e($hospital['id']) ?>"><div class="row g-3"><div class="col-md-6"><label class="form-label fw-semibold">Nom</label><input type="text" name="nom" class="form-control bg-light border-0" value="<?= e($hospital['nom']) ?>" required></div><div class="col-md-6"><label class="form-label fw-semibold">Gouvernorat</label><input type="text" name="gouvernorat" class="form-control bg-light border-0" value="<?= e($hospital['gouvernorat']) ?>"></div><div class="col-md-6"><label class="form-label fw-semibold">Téléphone</label><input type="text" name="telephone" class="form-control bg-light border-0" value="<?= e($hospital['telephone']) ?>"></div><div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" name="email" class="form-control bg-light border-0" value="<?= e($hospital['email']) ?>"></div><div class="col-md-6"><label class="form-label fw-semibold">Statut</label><select name="statut" class="form-select bg-light border-0"><option value="actif" <?= normalize_hospital_status($hospital['statut']) === 'actif' ? 'selected' : '' ?>>Actif</option><option value="inactif" <?= normalize_hospital_status($hospital['statut']) === 'inactif' ? 'selected' : '' ?>>Inactif</option></select></div><div class="col-12"><label class="form-label fw-semibold">Adresse</label><textarea name="adresse" class="form-control bg-light border-0" rows="2"><?= e($hospital['adresse']) ?></textarea></div></div><div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary rounded-pill px-4">Enregistrer</button></div></form></div></div></div></div>
            <div class="modal fade" id="modalDeleteHospital<?= e($hospital['id']) ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><h5 class="modal-title fw-bold text-danger"><i class="bi bi-exclamation-triangle me-2"></i>Supprimer hôpital</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p>Supprimer <strong><?= e($hospital['nom']) ?></strong> ?</p><div class="alert danger-note rounded-4 mb-0">La suppression sera refusée si des utilisateurs, rendez-vous, alertes ou disponibilités sont liés à cet hôpital.</div></div><div class="modal-footer border-0"><button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="delete_hospital"><input type="hidden" name="hospital_id" value="<?= e($hospital['id']) ?>"><button class="btn btn-danger rounded-pill px-4" type="submit">Supprimer</button></form></div></div></div></div>
        <?php endforeach; ?>

        <?php foreach ($localAdmins as $admin): ?>
            <div class="modal fade" id="modalEditAdmin<?= e($admin['id']) ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><h5 class="modal-title fw-bold brand-text"><i class="bi bi-pencil-square text-primary me-2"></i>Modifier admin local</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="update_local_admin"><input type="hidden" name="admin_id" value="<?= e($admin['id']) ?>"><div class="row g-3"><div class="col-md-6"><label class="form-label fw-semibold">Hôpital</label><select name="hopital_id" class="form-select bg-light border-0" required><?php foreach ($hospitals as $h): ?><option value="<?= e($h['id']) ?>" <?= (int)$admin['hopital_id'] === (int)$h['id'] ? 'selected' : '' ?>><?= e($h['nom']) ?></option><?php endforeach; ?></select></div><div class="col-md-6"><label class="form-label fw-semibold">Nom</label><input type="text" name="nom" class="form-control bg-light border-0" value="<?= e($admin['nom']) ?>" required></div><div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" name="email" class="form-control bg-light border-0" value="<?= e($admin['email']) ?>" required></div><div class="col-md-6"><label class="form-label fw-semibold">Nouveau mot de passe</label><input type="password" name="password" class="form-control bg-light border-0" minlength="8" placeholder="Laisser vide pour conserver"></div><?php if ($hasTelephone): ?><div class="col-md-6"><label class="form-label fw-semibold">Téléphone</label><input type="text" name="telephone" class="form-control bg-light border-0" value="<?= e($admin['telephone'] ?? '') ?>"></div><?php endif; ?><?php if ($hasPoste): ?><div class="col-md-6"><label class="form-label fw-semibold">Poste</label><input type="text" name="poste" class="form-control bg-light border-0" value="<?= e($admin['poste'] ?? '') ?>"></div><?php endif; ?><div class="col-md-6"><label class="form-label fw-semibold">Statut compte</label><select name="actif" class="form-select bg-light border-0"><option value="1" <?= (int)$admin['actif'] === 1 ? 'selected' : '' ?>>Actif</option><option value="0" <?= (int)$admin['actif'] === 0 ? 'selected' : '' ?>>Inactif</option></select></div></div><div class="d-flex justify-content-end gap-2 mt-4"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><button type="submit" class="btn btn-primary rounded-pill px-4">Enregistrer</button></div></form></div></div></div></div>
        <?php endforeach; ?>

        <?php foreach ($patients as $patient): ?>
            <div class="modal fade" id="modalPatient<?= e($patient['id']) ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><div><h5 class="modal-title fw-bold brand-text"><i class="bi bi-tools text-primary me-2"></i>Dossier patient</h5><small class="text-muted">Profil #<?= e($patient['id']) ?></small></div><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="update_patient_support"><input type="hidden" name="patient_id" value="<?= e($patient['id']) ?>"><div class="alert readonly-warning rounded-4">Seules les coordonnées et le statut du compte peuvent être ajustés ici.</div><div class="row g-3"><div class="col-md-6"><label class="form-label fw-semibold">Nom</label><input type="text" class="form-control bg-light border-0" value="<?= e($patient['nom']) ?>" disabled></div><div class="col-md-6"><label class="form-label fw-semibold">Email</label><input type="email" name="email" class="form-control bg-light border-0" value="<?= e($patient['email']) ?>" required></div><?php if ($hasTelephone): ?><div class="col-md-6"><label class="form-label fw-semibold">Téléphone</label><input type="text" name="telephone" class="form-control bg-light border-0" value="<?= e($patient['telephone'] ?? '') ?>"></div><?php endif; ?><div class="col-md-6"><label class="form-label fw-semibold">Statut compte</label><select name="actif" class="form-select bg-light border-0"><option value="1" <?= (int)$patient['actif'] === 1 ? 'selected' : '' ?>>Actif</option><option value="0" <?= (int)$patient['actif'] === 0 ? 'selected' : '' ?>>Inactif</option></select></div></div><div class="d-flex flex-wrap gap-2 justify-content-end mt-4"><button type="button" class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><?php if ((int)$patient['actif'] === 1): ?><button type="submit" name="action" value="deactivate_patient" class="btn btn-warning rounded-pill px-4">Désactiver</button><?php else: ?><button type="submit" name="action" value="activate_patient" class="btn btn-success rounded-pill px-4">Réactiver</button><?php endif; ?><button type="submit" class="btn btn-primary rounded-pill px-4">Enregistrer</button></div></form></div></div></div></div>
            <div class="modal fade" id="modalAnonPatient<?= e($patient['id']) ?>" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content glass-card border-0 shadow-lg"><div class="modal-header border-0"><h5 class="modal-title fw-bold text-warning"><i class="bi bi-incognito me-2"></i>Anonymiser patient</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><p>Anonymiser et désactiver <strong><?= e($patient['nom']) ?></strong> ?</p><div class="alert danger-note rounded-4 mb-0">Cette action remplace le nom/email/téléphone par des valeurs anonymisées, sans supprimer les rendez-vous historiques.</div></div><div class="modal-footer border-0"><button class="btn btn-light rounded-pill px-4" data-bs-dismiss="modal">Annuler</button><form method="POST"><input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>"><input type="hidden" name="action" value="anonymize_patient"><input type="hidden" name="patient_id" value="<?= e($patient['id']) ?>"><button class="btn btn-warning rounded-pill px-4" type="submit">Anonymiser</button></form></div></div></div></div>
        <?php endforeach; ?>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
    <script>
        setTimeout(function(){ document.querySelectorAll('.toast').forEach(function(t){ bootstrap.Toast.getOrCreateInstance(t).hide(); }); }, 5000);
        if (window.history.replaceState && window.location.search.includes('msg')) { const url = new URL(window.location); url.searchParams.delete('msg'); window.history.replaceState({}, '', url.pathname + (url.searchParams.toString() ? '?' + url.searchParams : '')); }
        document.addEventListener('DOMContentLoaded', function(){
            const tabNames = {
                '#tab-hospitals': 'hospitals',
                '#tab-admins': 'admins',
                '#tab-patients': 'patients'
            };
            const tabTriggers = document.querySelectorAll('[data-bs-toggle="tab"][href^="#tab-"], [data-bs-toggle="tab"][data-bs-target^="#tab-"]');

            function targetOf(trigger) {
                return trigger.getAttribute('data-bs-target') || trigger.getAttribute('href');
            }

            function syncActive(target) {
                tabTriggers.forEach(function(trigger) {
                    const isActive = targetOf(trigger) === target;
                    trigger.classList.toggle('active', isActive);
                    trigger.setAttribute('aria-selected', isActive ? 'true' : 'false');
                });
            }

            tabTriggers.forEach(function(trigger) {
                trigger.addEventListener('shown.bs.tab', function(event) {
                    const target = targetOf(event.target);
                    syncActive(target);
                    if (window.history.replaceState && tabNames[target]) {
                        const url = new URL(window.location);
                        url.searchParams.set('tab', tabNames[target]);
                        url.searchParams.delete('msg');
                        window.history.replaceState({}, '', url.pathname + '?' + url.searchParams.toString());
                    }
                });
            });

            const params = new URLSearchParams(window.location.search);
            const requested = params.get('tab');
            const initialTarget = requested === 'patients' || params.has('patient_search')
                ? '#tab-patients'
                : requested === 'admins'
                    ? '#tab-admins'
                    : '#tab-hospitals';
            const initialTrigger = document.querySelector('[data-bs-target="' + initialTarget + '"], [href="' + initialTarget + '"]');
            if (initialTrigger) {
                bootstrap.Tab.getOrCreateInstance(initialTrigger).show();
                syncActive(initialTarget);
            }
        });
    </script>
</body>
</html>
