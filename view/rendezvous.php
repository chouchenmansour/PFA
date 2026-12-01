<?php
session_start();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';

if (!isset($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'PATIENT') {
    header('Location: login.php');
    exit();
}

$patient_id = (int) $_SESSION['id'];
$patientNom = $_SESSION['nom'] ?? 'Patient';

if (empty($_SESSION['csrf_token_rdv'])) {
    $_SESSION['csrf_token_rdv'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token_rdv'];

function rdv_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function rdv_table_exists(PDO $db, string $table): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }

    try {
        $stmt = $db->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function rdv_column_exists(PDO $db, string $table, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table) || !preg_match('/^[A-Za-z0-9_]+$/', $column)) {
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

function rdv_normalize_status($value): string
{
    $value = strtoupper(trim((string) $value));
    $value = strtr($value, [
        'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Ë' => 'E',
        'À' => 'A', 'Â' => 'A', 'Ä' => 'A',
        'Ç' => 'C',
        'Ù' => 'U', 'Û' => 'U', 'Ü' => 'U',
        'Î' => 'I', 'Ï' => 'I',
        'Ô' => 'O', 'Ö' => 'O',
        ' ' => '_', '-' => '_'
    ]);
    return preg_replace('/_+/', '_', preg_replace('/[^A-Z0-9_]/', '_', $value));
}

function rdv_badge(string $status): array
{
    return match (rdv_normalize_status($status)) {
        'EN_ATTENTE', 'PENDING' => ['class' => 'bg-warning text-dark', 'text' => 'En attente secrétariat', 'icon' => 'bi-hourglass-split'],
        'VALIDE', 'VALIDEE', 'CONFIRME', 'CONFIRMEE' => ['class' => 'bg-success text-white', 'text' => 'Confirmé', 'icon' => 'bi-check-circle-fill'],
        'TERMINE', 'TERMINEE' => ['class' => 'bg-primary text-white', 'text' => 'Terminé', 'icon' => 'bi-check2-all'],
        'ANNULE', 'ANNULEE', 'REFUSE', 'REFUSEE' => ['class' => 'bg-danger text-white', 'text' => 'Annulé', 'icon' => 'bi-x-circle-fill'],
        default => ['class' => 'bg-secondary text-white', 'text' => $status ?: 'Non défini', 'icon' => 'bi-circle-fill'],
    };
}

function rdv_time_to_minutes(string $time): int
{
    $parts = explode(':', $time);
    return ((int) ($parts[0] ?? 0) * 60) + (int) ($parts[1] ?? 0);
}

function rdv_minutes_to_time(int $minutes): string
{
    return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
}

function rdv_safe_date_label(?string $date): string
{
    if (!$date) {
        return 'Date non définie';
    }

    $timestamp = strtotime($date);
    if (!$timestamp) {
        return $date;
    }

    return date('d/m/Y', $timestamp);
}

function rdv_redirect(string $msg): void
{
    header('Location: rendezvous.php?msg=' . urlencode($msg));
    exit();
}

function rdv_has_active_conflict(PDO $db, int $doctorId, string $date, string $start, string $end, ?int $excludeRdvId = null): bool
{
    $hasHeureFin = rdv_column_exists($db, 'rendez_vous', 'heure_fin');
    $statuses = ['EN_ATTENTE', 'VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE'];
    $statusPlaceholders = [];
    $params = [
        ':doctor_id' => $doctorId,
        ':date' => $date,
        ':start' => $start,
    ];

    foreach ($statuses as $i => $status) {
        $key = ':status' . $i;
        $statusPlaceholders[] = $key;
        $params[$key] = $status;
    }

    $excludeSql = '';
    if ($excludeRdvId !== null) {
        $excludeSql = 'AND id <> :exclude_id';
        $params[':exclude_id'] = $excludeRdvId;
    }

    if ($hasHeureFin) {
        $params[':end'] = $end;
        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE medecin_id = :doctor_id
              AND date = :date
              $excludeSql
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut < :end
              AND COALESCE(heure_fin, ADDTIME(heure_debut, '00:30:00')) > :start
        ";
    } else {
        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE medecin_id = :doctor_id
              AND date = :date
              $excludeSql
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut = :start
        ";
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return ((int) $stmt->fetchColumn()) > 0;
}

function rdv_patient_has_conflict(PDO $db, int $patientId, string $date, string $start, string $end): bool
{
    $hasHeureFin = rdv_column_exists($db, 'rendez_vous', 'heure_fin');
    $statuses = ['EN_ATTENTE', 'VALIDE', 'VALIDEE', 'VALIDÉ', 'VALIDÉE', 'CONFIRME', 'CONFIRMEE', 'CONFIRMÉ', 'CONFIRMÉE'];
    $statusPlaceholders = [];
    $params = [
        ':patient_id' => $patientId,
        ':date' => $date,
        ':start' => $start,
    ];

    foreach ($statuses as $i => $status) {
        $key = ':status' . $i;
        $statusPlaceholders[] = $key;
        $params[$key] = $status;
    }

    if ($hasHeureFin) {
        $params[':end'] = $end;
        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE patient_id = :patient_id
              AND date = :date
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut < :end
              AND COALESCE(heure_fin, ADDTIME(heure_debut, '00:30:00')) > :start
        ";
    } else {
        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE patient_id = :patient_id
              AND date = :date
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut = :start
        ";
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    return ((int) $stmt->fetchColumn()) > 0;
}

function rdv_load_prefilled_slot(PDO $db, array $input): ?array
{
    $dispoId = (int) ($input['disponibilite_id'] ?? 0);
    $doctorId = (int) ($input['medecin_id'] ?? 0);
    $date = trim((string) ($input['date'] ?? ''));
    $start = trim((string) ($input['heure'] ?? $input['heure_debut'] ?? ''));
    $end = trim((string) ($input['heure_fin'] ?? ''));

    if ($dispoId <= 0 || $doctorId <= 0 || $date === '' || $start === '') {
        return null;
    }

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return null;
    }

    if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $start)) {
        return null;
    }

    if (strlen($start) === 5) {
        $start .= ':00';
    }

    if ($end === '') {
        $end = rdv_minutes_to_time(rdv_time_to_minutes($start) + 30);
    } elseif (strlen($end) === 5) {
        $end .= ':00';
    }

    if ($end <= $start) {
        return null;
    }

    $hasDispoHopital = rdv_column_exists($db, 'disponibilites', 'hopital_id');
    $hasDispoSecteur = rdv_column_exists($db, 'disponibilites', 'secteur_id');
    $hasUserHopital = rdv_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasUserSecteur = rdv_column_exists($db, 'utilisateurs', 'secteur_id');
    $hasActif = rdv_column_exists($db, 'utilisateurs', 'actif');
    $hasVerification = rdv_column_exists($db, 'utilisateurs', 'verification_status');

    $selectDispoHopital = $hasDispoHopital ? ', d.hopital_id AS dispo_hopital_id' : ', NULL AS dispo_hopital_id';
    $selectDispoSecteur = $hasDispoSecteur ? ', d.secteur_id AS dispo_secteur_id' : ', NULL AS dispo_secteur_id';
    $selectUserHopital = $hasUserHopital ? ', m.hopital_id AS doctor_hopital_id' : ', NULL AS doctor_hopital_id';
    $selectUserSecteur = $hasUserSecteur ? ', m.secteur_id AS doctor_secteur_id' : ', NULL AS doctor_secteur_id';

    $joinHopital = '';
    $selectHopital = ', NULL AS hopital_nom, NULL AS region';
    if (rdv_table_exists($db, 'hopital') && ($hasDispoHopital || $hasUserHopital)) {
        $joinId = $hasDispoHopital && $hasUserHopital
            ? 'COALESCE(d.hopital_id, m.hopital_id)'
            : ($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id');
        $joinHopital = "LEFT JOIN hopital h ON h.id = $joinId";
        $selectHopital = ', h.nom AS hopital_nom, h.region';
    }

    $where = [
        'd.id = :dispo_id',
        'd.medecin_id = :doctor_id',
        'd.date = :date',
        "UPPER(COALESCE(d.statut, 'DISPONIBLE')) IN ('DISPONIBLE', 'AVAILABLE')",
        'd.heure_debut <= :slot_start',
        'd.heure_fin >= :slot_end',
        "m.role = 'MEDECIN'",
    ];

    if ($hasActif) {
        $where[] = 'm.actif = 1';
    }

    if ($hasVerification) {
        $where[] = "(m.verification_status IS NULL OR m.verification_status = 'APPROVED')";
    }

    $sql = "
        SELECT
            d.id AS disponibilite_id,
            d.medecin_id,
            d.date,
            d.heure_debut AS block_debut,
            d.heure_fin AS block_fin,
            d.max_rendez_vous,
            d.statut AS dispo_statut,
            m.nom AS medecin_nom,
            m.specialite
            $selectDispoHopital
            $selectDispoSecteur
            $selectUserHopital
            $selectUserSecteur
            $selectHopital
        FROM disponibilites d
        JOIN utilisateurs m ON m.id = d.medecin_id
        $joinHopital
        WHERE " . implode(' AND ', $where) . "
        LIMIT 1
    ";

    $stmt = $db->prepare($sql);
    $stmt->execute([
        ':dispo_id' => $dispoId,
        ':doctor_id' => $doctorId,
        ':date' => $date,
        ':slot_start' => $start,
        ':slot_end' => $end,
    ]);

    $slot = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$slot) {
        return null;
    }

    if (rdv_has_active_conflict($db, $doctorId, $date, $start, $end)) {
        $slot['conflict'] = true;
    } else {
        $slot['conflict'] = false;
    }

    $slot['slot_debut'] = $start;
    $slot['slot_fin'] = $end;
    $slot['hopital_id'] = $slot['dispo_hopital_id'] ?? $slot['doctor_hopital_id'] ?? null;
    $slot['secteur_id'] = $slot['dispo_secteur_id'] ?? $slot['doctor_secteur_id'] ?? null;

    return $slot;
}

function rdv_load_doctor_brief(PDO $db, int $doctorId): ?array
{
    if ($doctorId <= 0) {
        return null;
    }

    $hasUserHopital = rdv_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasActif = rdv_column_exists($db, 'utilisateurs', 'actif');
    $hasVerification = rdv_column_exists($db, 'utilisateurs', 'verification_status');

    $joinHopital = '';
    $selectHopital = ', NULL AS hopital_nom';
    if (rdv_table_exists($db, 'hopital') && $hasUserHopital) {
        $joinHopital = 'LEFT JOIN hopital h ON h.id = m.hopital_id';
        $selectHopital = ', h.nom AS hopital_nom';
    }

    $where = [
        'm.id = :doctor_id',
        "m.role = 'MEDECIN'",
    ];

    if ($hasActif) {
        $where[] = 'm.actif = 1';
    }

    if ($hasVerification) {
        $where[] = "(m.verification_status IS NULL OR m.verification_status = 'APPROVED')";
    }

    $stmt = $db->prepare("
        SELECT m.id, m.nom AS medecin_nom, m.specialite $selectHopital
        FROM utilisateurs m
        $joinHopital
        WHERE " . implode(' AND ', $where) . "
        LIMIT 1
    ");
    $stmt->execute([':doctor_id' => $doctorId]);
    $doctor = $stmt->fetch(PDO::FETCH_ASSOC);

    return $doctor ?: null;
}

function rdv_load_next_available_slot(PDO $db, int $doctorId, int $hopitalId = 0): ?array
{
    if ($doctorId <= 0 || !rdv_table_exists($db, 'disponibilites')) {
        return null;
    }

    $hasDispoHopital = rdv_column_exists($db, 'disponibilites', 'hopital_id');
    $hasDispoSecteur = rdv_column_exists($db, 'disponibilites', 'secteur_id');
    $hasUserHopital = rdv_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasUserSecteur = rdv_column_exists($db, 'utilisateurs', 'secteur_id');
    $hasActif = rdv_column_exists($db, 'utilisateurs', 'actif');
    $hasVerification = rdv_column_exists($db, 'utilisateurs', 'verification_status');

    $selectDispoHopital = $hasDispoHopital ? ', d.hopital_id AS dispo_hopital_id' : ', NULL AS dispo_hopital_id';
    $selectDispoSecteur = $hasDispoSecteur ? ', d.secteur_id AS dispo_secteur_id' : ', NULL AS dispo_secteur_id';
    $selectUserHopital = $hasUserHopital ? ', m.hopital_id AS doctor_hopital_id' : ', NULL AS doctor_hopital_id';
    $selectUserSecteur = $hasUserSecteur ? ', m.secteur_id AS doctor_secteur_id' : ', NULL AS doctor_secteur_id';

    $joinHopital = '';
    $selectHopital = ', NULL AS hopital_nom, NULL AS region';
    if (rdv_table_exists($db, 'hopital') && ($hasDispoHopital || $hasUserHopital)) {
        $joinId = $hasDispoHopital && $hasUserHopital
            ? 'COALESCE(d.hopital_id, m.hopital_id)'
            : ($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id');
        $joinHopital = "LEFT JOIN hopital h ON h.id = $joinId";
        $selectHopital = ', h.nom AS hopital_nom, h.region';
    }

    $where = [
        'd.medecin_id = :doctor_id',
        "CONCAT(d.date, ' ', d.heure_debut) >= NOW()",
        "UPPER(COALESCE(d.statut, 'DISPONIBLE')) IN ('DISPONIBLE', 'AVAILABLE')",
        "m.role = 'MEDECIN'",
    ];
    $params = [':doctor_id' => $doctorId];

    if ($hopitalId > 0 && ($hasDispoHopital || $hasUserHopital)) {
        $where[] = ($hasDispoHopital && $hasUserHopital)
            ? 'COALESCE(d.hopital_id, m.hopital_id) = :hopital_id'
            : (($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id') . ' = :hopital_id');
        $params[':hopital_id'] = $hopitalId;
    }

    if ($hasActif) {
        $where[] = 'm.actif = 1';
    }

    if ($hasVerification) {
        $where[] = "(m.verification_status IS NULL OR m.verification_status = 'APPROVED')";
    }

    $stmt = $db->prepare("
        SELECT
            d.id AS disponibilite_id,
            d.medecin_id,
            d.date,
            d.heure_debut AS block_debut,
            d.heure_fin AS block_fin,
            d.max_rendez_vous,
            d.statut AS dispo_statut,
            m.nom AS medecin_nom,
            m.specialite
            $selectDispoHopital
            $selectDispoSecteur
            $selectUserHopital
            $selectUserSecteur
            $selectHopital
        FROM disponibilites d
        JOIN utilisateurs m ON m.id = d.medecin_id
        $joinHopital
        WHERE " . implode(' AND ', $where) . "
        ORDER BY d.date ASC, d.heure_debut ASC
        LIMIT 80
    ");
    $stmt->execute($params);

    while ($slot = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $start = (string) $slot['block_debut'];
        $end = (string) ($slot['block_fin'] ?: '');

        if ($end === '') {
            $end = rdv_minutes_to_time(rdv_time_to_minutes($start) + 30);
        }

        $slot['slot_debut'] = $start;
        $slot['slot_fin'] = $end;
        $slot['hopital_id'] = $slot['dispo_hopital_id'] ?? $slot['doctor_hopital_id'] ?? null;
        $slot['secteur_id'] = $slot['dispo_secteur_id'] ?? $slot['doctor_secteur_id'] ?? null;
        $slot['conflict'] = rdv_has_active_conflict($db, $doctorId, (string) $slot['date'], $start, $end);

        if (empty($slot['conflict'])) {
            return $slot;
        }
    }

    return null;
}

function rdv_load_available_slots(PDO $db, int $doctorId, int $hopitalId = 0, int $limit = 12): array
{
    if ($doctorId <= 0 || !rdv_table_exists($db, 'disponibilites')) {
        return [];
    }

    $limit = max(1, min(60, $limit));
    $queryLimit = min(140, max(40, $limit * 4));

    $hasDispoHopital = rdv_column_exists($db, 'disponibilites', 'hopital_id');
    $hasDispoSecteur = rdv_column_exists($db, 'disponibilites', 'secteur_id');
    $hasUserHopital = rdv_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasUserSecteur = rdv_column_exists($db, 'utilisateurs', 'secteur_id');
    $hasActif = rdv_column_exists($db, 'utilisateurs', 'actif');
    $hasVerification = rdv_column_exists($db, 'utilisateurs', 'verification_status');

    $selectDispoHopital = $hasDispoHopital ? ', d.hopital_id AS dispo_hopital_id' : ', NULL AS dispo_hopital_id';
    $selectDispoSecteur = $hasDispoSecteur ? ', d.secteur_id AS dispo_secteur_id' : ', NULL AS dispo_secteur_id';
    $selectUserHopital = $hasUserHopital ? ', m.hopital_id AS doctor_hopital_id' : ', NULL AS doctor_hopital_id';
    $selectUserSecteur = $hasUserSecteur ? ', m.secteur_id AS doctor_secteur_id' : ', NULL AS doctor_secteur_id';

    $joinHopital = '';
    $selectHopital = ', NULL AS hopital_nom, NULL AS region';
    if (rdv_table_exists($db, 'hopital') && ($hasDispoHopital || $hasUserHopital)) {
        $joinId = $hasDispoHopital && $hasUserHopital
            ? 'COALESCE(d.hopital_id, m.hopital_id)'
            : ($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id');
        $joinHopital = "LEFT JOIN hopital h ON h.id = $joinId";
        $selectHopital = ', h.nom AS hopital_nom, h.region';
    }

    $where = [
        'd.medecin_id = :doctor_id',
        "CONCAT(d.date, ' ', d.heure_debut) >= NOW()",
        "UPPER(COALESCE(d.statut, 'DISPONIBLE')) IN ('DISPONIBLE', 'AVAILABLE')",
        "m.role = 'MEDECIN'",
    ];
    $params = [':doctor_id' => $doctorId];

    if ($hopitalId > 0 && ($hasDispoHopital || $hasUserHopital)) {
        $where[] = ($hasDispoHopital && $hasUserHopital)
            ? 'COALESCE(d.hopital_id, m.hopital_id) = :hopital_id'
            : (($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id') . ' = :hopital_id');
        $params[':hopital_id'] = $hopitalId;
    }

    if ($hasActif) {
        $where[] = 'm.actif = 1';
    }

    if ($hasVerification) {
        $where[] = "(m.verification_status IS NULL OR m.verification_status = 'APPROVED')";
    }

    $stmt = $db->prepare("
        SELECT
            d.id AS disponibilite_id,
            d.medecin_id,
            d.date,
            d.heure_debut AS block_debut,
            d.heure_fin AS block_fin,
            d.max_rendez_vous,
            d.statut AS dispo_statut,
            m.nom AS medecin_nom,
            m.specialite
            $selectDispoHopital
            $selectDispoSecteur
            $selectUserHopital
            $selectUserSecteur
            $selectHopital
        FROM disponibilites d
        JOIN utilisateurs m ON m.id = d.medecin_id
        $joinHopital
        WHERE " . implode(' AND ', $where) . "
        ORDER BY d.date ASC, d.heure_debut ASC
        LIMIT $queryLimit
    ");
    $stmt->execute($params);

    $slots = [];
    while ($slot = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $start = (string) $slot['block_debut'];
        $end = (string) ($slot['block_fin'] ?: '');

        if ($end === '') {
            $end = rdv_minutes_to_time(rdv_time_to_minutes($start) + 30);
        }

        $slot['slot_debut'] = $start;
        $slot['slot_fin'] = $end;
        $slot['hopital_id'] = $slot['dispo_hopital_id'] ?? $slot['doctor_hopital_id'] ?? null;
        $slot['secteur_id'] = $slot['dispo_secteur_id'] ?? $slot['doctor_secteur_id'] ?? null;
        $slot['conflict'] = rdv_has_active_conflict($db, $doctorId, (string) $slot['date'], $start, $end);

        if (empty($slot['conflict'])) {
            $slots[] = $slot;
            if (count($slots) >= $limit) {
                break;
            }
        }
    }

    return $slots;
}

function rdv_insert_appointment(PDO $db, int $patientId, array $slot): int
{
    $columns = [
        'patient_id' => $patientId,
        'medecin_id' => (int) $slot['medecin_id'],
        'date' => $slot['date'],
        'heure_debut' => $slot['slot_debut'],
        'statut' => 'EN_ATTENTE',
    ];

    if (rdv_column_exists($db, 'rendez_vous', 'heure_fin')) {
        $columns['heure_fin'] = $slot['slot_fin'];
    }

    if (rdv_column_exists($db, 'rendez_vous', 'emergency_case')) {
        $columns['emergency_case'] = 0;
    }

    if (rdv_column_exists($db, 'rendez_vous', 'validated_by')) {
        $columns['validated_by'] = null;
    }

    if (rdv_column_exists($db, 'rendez_vous', 'hopital_id')) {
        $columns['hopital_id'] = $slot['hopital_id'] !== null ? (int) $slot['hopital_id'] : null;
    }

    if (rdv_column_exists($db, 'rendez_vous', 'secteur_id')) {
        $columns['secteur_id'] = $slot['secteur_id'] !== null ? (int) $slot['secteur_id'] : null;
    }

    if (rdv_column_exists($db, 'rendez_vous', 'hidden_for_doctor')) {
        $columns['hidden_for_doctor'] = 0;
    }

    $fieldSql = '`' . implode('`, `', array_keys($columns)) . '`';
    $placeholderSql = ':' . implode(', :', array_keys($columns));

    $stmt = $db->prepare("INSERT INTO rendez_vous ($fieldSql) VALUES ($placeholderSql)");
    $stmt->execute($columns);

    return (int) $db->lastInsertId();
}

function rdv_create_notification(PDO $db, int $userId, string $message, string $type = 'RENDEZ_VOUS_EN_ATTENTE'): void
{
    if (!rdv_table_exists($db, 'notifications')) {
        return;
    }

    try {
        $columns = [
            'utilisateur_id' => $userId,
            'message' => $message,
            'type' => $type,
        ];

        if (rdv_column_exists($db, 'notifications', 'lu')) {
            $columns['lu'] = 0;
        }

        $fieldSql = '`' . implode('`, `', array_keys($columns)) . '`';
        $placeholderSql = ':' . implode(', :', array_keys($columns));

        $stmt = $db->prepare("INSERT INTO notifications ($fieldSql) VALUES ($placeholderSql)");
        $stmt->execute($columns);
    } catch (Throwable $e) {
        // Notification failure should not break booking.
    }
}

$message = $_GET['msg'] ?? '';
$prefilledSlot = null;
$selectedDoctor = null;
$bookingSource = $_GET['source'] ?? '';
$availableSlots = [];

if ($bookingSource === 'bfs' || isset($_GET['disponibilite_id'])) {
    $prefilledSlot = rdv_load_prefilled_slot($db, $_GET);
    if ($prefilledSlot) {
        $selectedDoctorId = (int) $prefilledSlot['medecin_id'];
        $selectedDoctor = rdv_load_doctor_brief($db, $selectedDoctorId);
        $availableSlots = rdv_load_available_slots($db, $selectedDoctorId, (int) ($prefilledSlot['hopital_id'] ?? 0), 18);
    }
} elseif (isset($_GET['medecin_id'])) {
    $selectedDoctorId = (int) $_GET['medecin_id'];
    $selectedDoctor = rdv_load_doctor_brief($db, $selectedDoctorId);
    $availableSlots = rdv_load_available_slots($db, $selectedDoctorId, (int) ($_GET['hopital_id'] ?? 0), 18);
    $prefilledSlot = $availableSlots[0] ?? rdv_load_next_available_slot($db, $selectedDoctorId, (int) ($_GET['hopital_id'] ?? 0));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($csrfToken, $token)) {
        rdv_redirect('csrf');
    }

    if ($action === 'book_bfs_slot') {
        $slot = rdv_load_prefilled_slot($db, $_POST);

        if (!$slot) {
            rdv_redirect('slot_invalid');
        }

        if (!empty($slot['conflict'])) {
            rdv_redirect('slot_taken');
        }

        if (rdv_patient_has_conflict($db, $patient_id, $slot['date'], $slot['slot_debut'], $slot['slot_fin'])) {
            rdv_redirect('patient_conflict');
        }

        $slotDateTime = strtotime($slot['date'] . ' ' . $slot['slot_debut']);
        if ($slotDateTime !== false && $slotDateTime < time()) {
            rdv_redirect('slot_past');
        }

        try {
            $db->beginTransaction();

            // Re-check inside transaction to reduce double-booking risk.
            $recheckedSlot = rdv_load_prefilled_slot($db, $_POST);
            if (!$recheckedSlot || !empty($recheckedSlot['conflict'])) {
                $db->rollBack();
                rdv_redirect('slot_taken');
            }

            if (rdv_patient_has_conflict($db, $patient_id, $recheckedSlot['date'], $recheckedSlot['slot_debut'], $recheckedSlot['slot_fin'])) {
                $db->rollBack();
                rdv_redirect('patient_conflict');
            }

            $rdvId = rdv_insert_appointment($db, $patient_id, $recheckedSlot);
            rdv_create_notification($db, $patient_id, "Votre demande de rendez-vous a été envoyée au secrétariat.");

            $db->commit();

            header('Location: rendezvous.php?msg=booked&rdv_id=' . urlencode((string) $rdvId));
            exit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            rdv_redirect('error');
        }
    }
}

$appointments = [];
try {
    $hasRdvHopital = rdv_column_exists($db, 'rendez_vous', 'hopital_id');
    $hasDoctorHopital = rdv_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasHeureFin = rdv_column_exists($db, 'rendez_vous', 'heure_fin');
    $hasEmergency = rdv_column_exists($db, 'rendez_vous', 'emergency_case');

    $selectHeureFin = $hasHeureFin ? ', r.heure_fin' : ', NULL AS heure_fin';
    $selectEmergency = $hasEmergency ? ', r.emergency_case' : ', 0 AS emergency_case';

    $joinHopital = '';
    $selectHopital = ', NULL AS hopital_nom';
    if (rdv_table_exists($db, 'hopital') && ($hasRdvHopital || $hasDoctorHopital)) {
        $joinId = $hasRdvHopital && $hasDoctorHopital
            ? 'COALESCE(r.hopital_id, m.hopital_id)'
            : ($hasRdvHopital ? 'r.hopital_id' : 'm.hopital_id');
        $joinHopital = "LEFT JOIN hopital h ON h.id = $joinId";
        $selectHopital = ', h.nom AS hopital_nom';
    }

    $stmt = $db->prepare("
        SELECT
            r.id,
            r.date,
            r.heure_debut,
            r.statut,
            m.nom AS medecin_nom,
            m.specialite
            $selectHeureFin
            $selectEmergency
            $selectHopital
        FROM rendez_vous r
        JOIN utilisateurs m ON m.id = r.medecin_id
        $joinHopital
        WHERE r.patient_id = :patient_id
        ORDER BY r.date DESC, r.heure_debut DESC, r.id DESC
    ");
    $stmt->execute([':patient_id' => $patient_id]);
    $appointments = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $appointments = [];
}

$patientInitials = strtoupper(substr(trim($patientNom), 0, 2));
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes Rendez-vous | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        :root {
            --navy: #0b3b5f;
            --mint: #2dd4bf;
            --orange: #f59e0b;
            --soft: rgba(255,255,255,0.72);
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(circle at top left, rgba(45, 212, 191, 0.22), transparent 32%),
                radial-gradient(circle at bottom right, rgba(245, 158, 11, 0.12), transparent 34%),
                linear-gradient(135deg, #f8fcff 0%, #eef9f7 52%, #f7fbff 100%);
            overflow-x: hidden;
        }

        .brand-text { color: var(--navy); }

        .glass-card, .glass-panel {
            background: rgba(255,255,255,0.72);
            border: 1px solid rgba(255,255,255,0.62);
            box-shadow: 0 24px 70px rgba(11, 59, 95, 0.12);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border-radius: 26px;
        }

        .rdv-choice-card {
            background: linear-gradient(135deg, rgba(255,255,255,0.92), rgba(204,251,241,0.42));
            border: 1px solid rgba(45,212,191,0.28);
        }

        .slot-detail {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.9rem;
        }

        .slot-pill {
            border-radius: 18px;
            background: rgba(255,255,255,0.70);
            border: 1px solid rgba(11,59,95,0.08);
            padding: 0.85rem;
        }

        .slot-options {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(185px, 1fr));
            gap: 0.8rem;
        }

        .slot-option {
            display: block;
            color: inherit;
            text-decoration: none;
            border-radius: 18px;
            background: rgba(255,255,255,0.72);
            border: 1px solid rgba(11,59,95,0.10);
            padding: 0.9rem 1rem;
        }

        .slot-option:hover,
        .slot-option.active {
            background: rgba(204,251,241,0.54);
            border-color: rgba(45,212,191,0.55);
        }

        .timeline {
            position: relative;
            padding-left: 1.35rem;
            margin-left: 0.35rem;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0.2rem;
            bottom: 0.2rem;
            width: 3px;
            border-radius: 999px;
            background: linear-gradient(180deg, rgba(45,212,191,0.85), rgba(11,59,95,0.15));
        }

        .timeline-item {
            position: relative;
            margin-bottom: 1.2rem;
            padding-left: 1.2rem;
        }

        .timeline-dot {
            position: absolute;
            left: -1.85rem;
            top: 0.4rem;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: var(--mint);
            border: 4px solid white;
            box-shadow: 0 0 0 5px rgba(45,212,191,0.16);
        }

        .appointment-card {
            background: rgba(255,255,255,0.68);
            border: 1px solid rgba(255,255,255,0.72);
            border-radius: 20px;
            padding: 1rem;
            transition: transform .2s ease, background .2s ease;
        }

        .appointment-card:hover {
            transform: translateX(4px);
            background: rgba(255,255,255,0.86);
        }

        .sidebar-logout {
            color: #dc2626 !important;
            border-radius: 14px;
        }

        .sidebar-logout:hover {
            background: rgba(220,38,38,0.08);
        }

        @media (max-width: 768px) {
            .slot-detail { grid-template-columns: 1fr; }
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
        <a href="patient_dashboard.php" class="sidebar-brand fw-bold fs-4 text-decoration-none px-4 mb-4 brand-text d-flex align-items-center gap-2">
            <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
        </a>

        <div class="sidebar-profile">
            <div class="profile-circle" style="background: linear-gradient(135deg, var(--navy), var(--mint)); color: white;">
                <?= rdv_e($patientInitials) ?>
            </div>
            <div>
                <h6 class="mb-0 fw-bold brand-text" style="font-size:.9rem;"><?= rdv_e($patientNom) ?></h6>
                <small class="text-muted" style="font-size:.75rem;">Patient</small>
            </div>
        </div>

        <div class="nav flex-column flex-grow-1">
            <a class="nav-link" href="patient_dashboard.php"><i class="bi bi-grid-1x2"></i> Tableau de bord</a>
            <a class="nav-link" href="search_doctors.php"><i class="bi bi-search"></i> Trouver un médecin</a>
            <a class="nav-link active" href="rendezvous.php"><i class="bi bi-calendar-event"></i> Rendez-vous</a>
            <a class="nav-link" href="chatbot.php"><i class="bi bi-robot"></i> Assistant IA</a>
            <a class="nav-link" href="user_profile.php"><i class="bi bi-person"></i> Mon profil</a>
        </div>

        <div class="nav flex-column mt-auto px-3">
            <hr class="text-muted opacity-25">
            <a class="nav-link sidebar-logout" href="logout.php">
                <i class="bi bi-box-arrow-right"></i> Déconnexion
            </a>
        </div>
    </nav>

    <header class="dashboard-header glass-panel shadow-sm">
        <div>
            <h4 class="mb-0 fw-bold brand-text">Mes Rendez-vous</h4>
            <small class="text-muted">Réservation et suivi de vos demandes</small>
        </div>
    </header>

    <main class="main-content">
        <?php if ($message): ?>
            <?php
                $msgMap = [
                    'booked' => ['success', 'Votre demande de rendez-vous a été envoyée au secrétariat.'],
                    'slot_invalid' => ['danger', 'Le créneau sélectionné est invalide ou n’est plus disponible.'],
                    'slot_taken' => ['warning', 'Ce créneau vient d’être réservé par un autre patient. Relancez la recherche.'],
                    'patient_conflict' => ['warning', 'Vous avez déjà un rendez-vous actif sur ce créneau horaire.'],
                    'slot_past' => ['warning', 'Ce créneau est déjà passé.'],
                    'csrf' => ['danger', 'Session expirée. Rechargez la page puis réessayez.'],
                    'error' => ['danger', 'Une erreur est survenue pendant la réservation.'],
                ];
                [$alertClass, $alertText] = $msgMap[$message] ?? ['info', $message];
            ?>
            <div class="alert alert-<?= rdv_e($alertClass) ?> rounded-4 shadow-sm mb-4">
                <?= rdv_e($alertText) ?>
                <?php if (isset($_GET['rdv_id'])): ?>
                    <span class="fw-bold">Référence RDV #<?= rdv_e($_GET['rdv_id']) ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <section class="glass-card rdv-choice-card p-4 p-lg-5 mb-4">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 mb-3">
                        <i class="bi bi-calendar2-check me-1"></i> Créneau recommandé
                    </span>
                    <h1 class="fw-bold brand-text mb-2" style="font-size:clamp(2rem,4vw,3rem);">Réserver un créneau</h1>
                    <p class="text-muted fs-5 mb-0">
                        <?php if ($bookingSource === 'search' || $bookingSource === 'selected'): ?>
                            Sahtek propose le prochain créneau disponible pour le médecin sélectionné.
                        <?php else: ?>
                            L’Assistant IA recommande la spécialité, puis Sahtek propose le premier créneau disponible.
                        <?php endif; ?>
                    </p>
                </div>

                <a href="<?= ($bookingSource === 'search' || $bookingSource === 'selected') ? 'search_doctors.php' : 'chatbot.php' ?>" class="btn btn-primary rounded-pill px-4">
                    <i class="bi <?= ($bookingSource === 'search' || $bookingSource === 'selected') ? 'bi-search' : 'bi-robot' ?> me-1"></i> <?= ($bookingSource === 'search' || $bookingSource === 'selected') ? 'Choisir un autre médecin' : 'Rechercher avec l’IA' ?>
                </a>
            </div>

            <?php if ($prefilledSlot): ?>
                <?php if (!empty($prefilledSlot['conflict'])): ?>
                    <div class="alert alert-warning rounded-4 mb-0">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        Ce créneau n’est plus disponible. Retournez vers l’assistant IA pour relancer la recherche.
                    </div>
                <?php else: ?>
                    <div class="glass-card p-4" style="background:rgba(255,255,255,0.62);">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                            <div>
                                <h5 class="fw-bold brand-text mb-1">Créneau proposé</h5>
                                <small class="text-muted">Ce créneau est recommandé selon les disponibilités publiées.</small>
                            </div>
                            <span class="badge bg-success rounded-pill px-3 py-2">
                                <i class="bi bi-check-circle-fill me-1"></i> Disponible
                            </span>
                        </div>

                        <div class="slot-detail mb-4">
                            <div class="slot-pill">
                                <small class="text-muted d-block">Médecin</small>
                                <strong class="brand-text"> <?= rdv_e($prefilledSlot['medecin_nom'] ?? 'Médecin') ?></strong>
                            </div>
                            <div class="slot-pill">
                                <small class="text-muted d-block">Spécialité</small>
                                <strong class="brand-text"><?= rdv_e($prefilledSlot['specialite'] ?? 'Non spécifiée') ?></strong>
                            </div>
                            <div class="slot-pill">
                                <small class="text-muted d-block">Hôpital</small>
                                <strong class="brand-text"><?= rdv_e($prefilledSlot['hopital_nom'] ?? 'Hôpital public') ?></strong>
                            </div>
                            <div class="slot-pill">
                                <small class="text-muted d-block">Date & heure</small>
                                <strong class="brand-text">
                                    <?= rdv_e(rdv_safe_date_label($prefilledSlot['date'] ?? null)) ?>,
                                    <?= rdv_e(substr($prefilledSlot['slot_debut'] ?? '', 0, 5)) ?> - <?= rdv_e(substr($prefilledSlot['slot_fin'] ?? '', 0, 5)) ?>
                                </strong>
                            </div>
                        </div>

                        <form method="POST" class="d-flex flex-wrap justify-content-end gap-2">
                            <input type="hidden" name="csrf_token" value="<?= rdv_e($csrfToken) ?>">
                            <input type="hidden" name="action" value="book_bfs_slot">
                            <input type="hidden" name="source" value="<?= rdv_e($bookingSource ?: 'selected') ?>">
                            <input type="hidden" name="disponibilite_id" value="<?= rdv_e($prefilledSlot['disponibilite_id']) ?>">
                            <input type="hidden" name="medecin_id" value="<?= rdv_e($prefilledSlot['medecin_id']) ?>">
                            <input type="hidden" name="date" value="<?= rdv_e($prefilledSlot['date']) ?>">
                            <input type="hidden" name="heure" value="<?= rdv_e($prefilledSlot['slot_debut']) ?>">
                            <input type="hidden" name="heure_fin" value="<?= rdv_e($prefilledSlot['slot_fin']) ?>">

                            <?php if (!empty($availableSlots)): ?>
                                <a href="#available-slots" data-no-transition class="btn btn-light rounded-pill px-4">Changer de créneau</a>
                            <?php else: ?>
                                <a href="<?= ($bookingSource === 'search' || $bookingSource === 'selected') ? 'search_doctors.php' : 'chatbot.php' ?>" class="btn btn-light rounded-pill px-4">Changer de créneau</a>
                            <?php endif; ?>
                            <button type="submit" class="btn btn-primary rounded-pill px-4">
                                <i class="bi bi-calendar-plus me-1"></i> Confirmer la demande
                            </button>
                        </form>
                    </div>

                    <?php if (!empty($availableSlots)): ?>
                        <div id="available-slots" class="glass-card p-4 mt-4" style="background:rgba(255,255,255,0.54);">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                <div>
                                    <h5 class="fw-bold brand-text mb-1">Autres créneaux disponibles</h5>
                                    <small class="text-muted">Choisissez un horaire, puis confirmez la demande.</small>
                                </div>
                                <span class="badge bg-white text-muted border rounded-pill px-3 py-2">
                                    <?= count($availableSlots) ?> option(s)
                                </span>
                            </div>

                            <div class="slot-options">
                                <?php foreach ($availableSlots as $slotOption): ?>
                                    <?php
                                        $isSelectedSlot =
                                            (int) ($slotOption['disponibilite_id'] ?? 0) === (int) ($prefilledSlot['disponibilite_id'] ?? 0)
                                            && (string) ($slotOption['date'] ?? '') === (string) ($prefilledSlot['date'] ?? '')
                                            && (string) ($slotOption['slot_debut'] ?? '') === (string) ($prefilledSlot['slot_debut'] ?? '');
                                        $slotUrl = 'rendezvous.php?' . http_build_query([
                                            'source' => 'selected',
                                            'medecin_id' => (int) ($slotOption['medecin_id'] ?? 0),
                                            'hopital_id' => (int) ($slotOption['hopital_id'] ?? 0),
                                            'disponibilite_id' => (int) ($slotOption['disponibilite_id'] ?? 0),
                                            'date' => $slotOption['date'] ?? '',
                                            'heure' => $slotOption['slot_debut'] ?? '',
                                            'heure_fin' => $slotOption['slot_fin'] ?? '',
                                        ]);
                                    ?>
                                    <a href="<?= rdv_e($slotUrl) ?>#available-slots" class="slot-option <?= $isSelectedSlot ? 'active' : '' ?>" data-no-transition>
                                        <span class="d-block fw-bold brand-text">
                                            <i class="bi bi-calendar2-week me-1"></i><?= rdv_e(rdv_safe_date_label($slotOption['date'] ?? null)) ?>
                                        </span>
                                        <span class="d-block text-muted small mt-1">
                                            <i class="bi bi-clock me-1"></i>
                                            <?= rdv_e(substr($slotOption['slot_debut'] ?? '', 0, 5)) ?> - <?= rdv_e(substr($slotOption['slot_fin'] ?? '', 0, 5)) ?>
                                        </span>
                                        <?php if ($isSelectedSlot): ?>
                                            <span class="badge bg-success rounded-pill mt-2">Sélectionné</span>
                                        <?php endif; ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            <?php elseif ($selectedDoctor): ?>
                <div class="alert alert-warning rounded-4 mb-0">
                    <i class="bi bi-calendar2-x-fill me-1"></i>
                    Aucun créneau disponible pour <strong><?= rdv_e($selectedDoctor['medecin_nom'] ?? 'ce médecin') ?></strong> pour le moment.
                    Essayez un autre médecin ou relancez l’assistant IA.
                </div>
            <?php else: ?>
                <div class="alert alert-info rounded-4 mb-0">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Aucun créneau sélectionné. Choisissez un médecin depuis la recherche ou lancez l’Assistant IA pour obtenir une recommandation.
                </div>
            <?php endif; ?>
        </section>

        <section class="glass-card p-4 p-lg-5">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h5 class="fw-bold brand-text mb-1">Historique de vos rendez-vous</h5>
                    <small class="text-muted">Les demandes sont validées ou refusées par le secrétariat.</small>
                </div>
                <span class="badge bg-white text-muted border rounded-pill px-3 py-2">
                    <?= count($appointments) ?> rendez-vous
                </span>
            </div>

            <?php if (empty($appointments)): ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-calendar2-x d-block mb-3" style="font-size:3rem;opacity:.45;"></i>
                    Aucun rendez-vous enregistré.
                </div>
            <?php else: ?>
                <div class="timeline">
                    <?php foreach ($appointments as $rdv): ?>
                        <?php
                            $badge = rdv_badge((string) ($rdv['statut'] ?? ''));
                            $timeLabel = substr((string) ($rdv['heure_debut'] ?? ''), 0, 5);
                            if (!empty($rdv['heure_fin'])) {
                                $timeLabel .= ' - ' . substr((string) $rdv['heure_fin'], 0, 5);
                            }
                        ?>
                        <article class="timeline-item">
                            <span class="timeline-dot"></span>
                            <div class="appointment-card">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                                    <div>
                                        <div class="fw-bold brand-text mb-1">
                                            <?= rdv_e(rdv_safe_date_label($rdv['date'] ?? null)) ?> · <?= rdv_e($timeLabel) ?>
                                        </div>
                                        <h6 class="fw-bold mb-1"> <?= rdv_e($rdv['medecin_nom'] ?? 'Médecin') ?></h6>
                                        <div class="text-muted small">
                                            <?= rdv_e($rdv['specialite'] ?? 'Médecine') ?>
                                            <?php if (!empty($rdv['hopital_nom'])): ?>
                                                · <?= rdv_e($rdv['hopital_nom']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <?php if (!empty($rdv['emergency_case'])): ?>
                                            <span class="badge bg-danger mt-2">Urgence signalée</span>
                                        <?php endif; ?>
                                    </div>

                                    <span class="badge rounded-pill px-3 py-2 <?= rdv_e($badge['class']) ?>">
                                        <i class="bi <?= rdv_e($badge['icon']) ?> me-1"></i><?= rdv_e($badge['text']) ?>
                                    </span>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
</body>
</html>
