<?php
// view/secretaire_dashboard.php
session_start();

// Empêcher la mise en cache du navigateur
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

date_default_timezone_set('Africa/Tunis');

require_once '../config/database.php';

if (!isset($_SESSION['id']) || ($_SESSION['role'] ?? '') !== 'SECRETAIRE') {
    header('Location: login.php');
    exit();
}

$secretaire_id = (int) $_SESSION['id'];
$secretaireNom = $_SESSION['nom'] ?? 'Secrétariat';

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function table_exists(PDO $db, string $table): bool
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

function set_flash(string $message, string $type = 'success'): void
{
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;
}

function redirect_tab(string $tab = 'rdv'): void
{
    $allowed = ['rdv', 'medecins', 'disponibilites'];
    if (!in_array($tab, $allowed, true)) {
        $tab = 'rdv';
    }

    header('Location: secretaire_dashboard.php?tab=' . urlencode($tab));
    exit();
}

function initials_from_name($name): string
{
    $name = trim((string) $name);
    if ($name === '') {
        return 'SC';
    }

    $parts = preg_split('/\s+/', $name);
    if (count($parts) >= 2) {
        return strtoupper(substr($parts[0], 0, 1) . substr($parts[1], 0, 1));
    }

    return strtoupper(substr($name, 0, 2));
}

function doctor_display_name($name): string
{
    $name = trim((string) $name);
    return preg_replace('/^(?:Dr\.?\s+){2,}/i', 'Dr. ', $name) ?? $name;
}

function status_badge_class($status): string
{
    $status = strtoupper(trim((string) $status));

    if ($status === 'DISPONIBLE') {
        return 'badge-dispo';
    }

    if ($status === 'INDISPONIBLE') {
        return 'badge-indispo';
    }

    return 'badge-urgence';
}

function status_label($status): string
{
    $status = strtoupper(trim((string) $status));

    if ($status === 'DISPONIBLE') {
        return 'Disponible';
    }

    if ($status === 'INDISPONIBLE') {
        return 'Indisponible';
    }

    if ($status === 'URGENCE') {
        return 'En Urgence';
    }

    return $status ?: 'Non défini';
}

function get_dispo_meta(PDO $db): array
{
    if (!table_exists($db, 'disponibilites')) {
        return [
            'exists' => false,
            'date_col' => null,
            'has_heure_fin' => false,
            'has_hopital_id' => false,
            'has_secteur_id' => false,
            'has_statut' => false,
            'has_max_rendez_vous' => false,
            'has_created_at' => false,
        ];
    }

    $dateCol = null;
    if (column_exists($db, 'disponibilites', 'date')) {
        $dateCol = 'date';
    } elseif (column_exists($db, 'disponibilites', 'date_dispo')) {
        $dateCol = 'date_dispo';
    }

    return [
        'exists' => true,
        'date_col' => $dateCol,
        'has_heure_fin' => column_exists($db, 'disponibilites', 'heure_fin'),
        'has_hopital_id' => column_exists($db, 'disponibilites', 'hopital_id'),
        'has_secteur_id' => column_exists($db, 'disponibilites', 'secteur_id'),
        'has_statut' => column_exists($db, 'disponibilites', 'statut'),
        'has_max_rendez_vous' => column_exists($db, 'disponibilites', 'max_rendez_vous'),
        'has_created_at' => column_exists($db, 'disponibilites', 'created_at'),
    ];
}

function doctor_belongs_to_secretary_scope(PDO $db, int $doctorId, int $hopitalId, int $secteurId, bool $hasActif, bool $hasVerification): bool
{
    $conditions = [
        "id = :doctor_id",
        "role = 'MEDECIN'",
        "hopital_id = :hopital_id",
        "secteur_id = :secteur_id"
    ];

    if ($hasActif) {
        $conditions[] = "actif = 1";
    }

    if ($hasVerification) {
        $conditions[] = "(verification_status IS NULL OR verification_status = 'APPROVED')";
    }

    $stmt = $db->prepare("SELECT id FROM utilisateurs WHERE " . implode(' AND ', $conditions) . " LIMIT 1");
    $stmt->execute([
        ':doctor_id' => $doctorId,
        ':hopital_id' => $hopitalId,
        ':secteur_id' => $secteurId,
    ]);

    return (bool) $stmt->fetchColumn();
}

function notify_patient(PDO $db, int $patientId, string $message, string $type): void
{
    if ($patientId <= 0 || !table_exists($db, 'notifications')) {
        return;
    }

    try {
        $db->prepare("INSERT INTO notifications (utilisateur_id, message, type) VALUES (:u, :m, :t)")
           ->execute([
               ':u' => $patientId,
               ':m' => $message,
               ':t' => $type,
           ]);
    } catch (Throwable $e) {
        // Notification non bloquante.
    }
}

function generate_time_slots(string $date, string $startTime, string $endTime, int $durationMinutes): array
{
    $start = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $startTime);
    $end = DateTime::createFromFormat('Y-m-d H:i', $date . ' ' . $endTime);

    if (!$start || !$end || $durationMinutes <= 0 || $start >= $end) {
        return [];
    }

    $slots = [];
    $cursor = clone $start;

    while ($cursor < $end) {
        $slotEnd = clone $cursor;
        $slotEnd->modify('+' . $durationMinutes . ' minutes');

        if ($slotEnd > $end) {
            break;
        }

        $slots[] = [
            'heure_debut' => $cursor->format('H:i:s'),
            'heure_fin' => $slotEnd->format('H:i:s'),
        ];

        $cursor = $slotEnd;
    }

    return $slots;
}

function insert_availability_slot(PDO $db, array $meta, int $doctorId, int $hopitalId, int $secteurId, string $date, string $start, string $end): bool
{
    if (!$meta['exists'] || !$meta['date_col']) {
        return false;
    }

    $dateCol = $meta['date_col'];

    $duplicateSql = "
        SELECT id
        FROM disponibilites
        WHERE medecin_id = :medecin_id
          AND `$dateCol` = :date_value
          AND heure_debut = :heure_debut
        LIMIT 1
    ";

    $stmtDuplicate = $db->prepare($duplicateSql);
    $stmtDuplicate->execute([
        ':medecin_id' => $doctorId,
        ':date_value' => $date,
        ':heure_debut' => $start,
    ]);

    if ($stmtDuplicate->fetchColumn()) {
        return false;
    }

    $data = [
        'medecin_id' => $doctorId,
        $dateCol => $date,
        'heure_debut' => $start,
    ];

    if ($meta['has_heure_fin']) {
        $data['heure_fin'] = $end;
    }

    if ($meta['has_max_rendez_vous']) {
        $data['max_rendez_vous'] = 1;
    }

    if ($meta['has_hopital_id']) {
        $data['hopital_id'] = $hopitalId;
    }

    if ($meta['has_secteur_id']) {
        $data['secteur_id'] = $secteurId;
    }

    if ($meta['has_statut']) {
        $data['statut'] = 'DISPONIBLE';
    }

    if ($meta['has_created_at']) {
        $data['created_at'] = date('Y-m-d H:i:s');
    }

    $columns = array_keys($data);
    $columnSql = '`' . implode('`, `', $columns) . '`';
    $placeholderSql = ':' . implode(', :', $columns);

    $stmt = $db->prepare("INSERT INTO disponibilites ($columnSql) VALUES ($placeholderSql)");
    return $stmt->execute($data);
}

$hasHopitalId = column_exists($db, 'utilisateurs', 'hopital_id');
$hasSecteurId = column_exists($db, 'utilisateurs', 'secteur_id');
$hasActif = column_exists($db, 'utilisateurs', 'actif');
$hasVerification = column_exists($db, 'utilisateurs', 'verification_status');
$hasStatutDispo = column_exists($db, 'utilisateurs', 'statut_dispo');
$hasTelephone = column_exists($db, 'utilisateurs', 'telephone');
$hasSpecialite = column_exists($db, 'utilisateurs', 'specialite');
$hasPoste = column_exists($db, 'utilisateurs', 'poste');
$hasSecteursTable = table_exists($db, 'secteurs');
$hasRdvHopitalId = table_exists($db, 'rendez_vous') && column_exists($db, 'rendez_vous', 'hopital_id');
$hasRdvSecteurId = table_exists($db, 'rendez_vous') && column_exists($db, 'rendez_vous', 'secteur_id');
$hasRdvHeureFin = table_exists($db, 'rendez_vous') && column_exists($db, 'rendez_vous', 'heure_fin');
$hasValidatedBy = table_exists($db, 'rendez_vous') && column_exists($db, 'rendez_vous', 'validated_by');
$dispoMeta = get_dispo_meta($db);

$blockingError = '';
$secretary = null;
$hopital_id = null;
$secteur_id = null;
$hopitalNom = 'Hôpital local';
$secteurNom = 'Secteur non défini';

if (!$hasHopitalId || !$hasSecteurId) {
    $blockingError = "La page Secrétaire nécessite utilisateurs.hopital_id et utilisateurs.secteur_id. Assignez chaque secrétaire à un hôpital et à un secteur.";
} elseif (!$dispoMeta['exists'] || !$dispoMeta['date_col']) {
    $blockingError = "Cet espace doit être finalisé avant utilisation.";
} else {
    $secretaryColumns = ['id', 'nom', 'email', 'role', 'hopital_id', 'secteur_id'];
    $secretarySql = '`' . implode('`, `', $secretaryColumns) . '`';

    $scopeConditions = ["id = :id", "role = 'SECRETAIRE'"];
    if ($hasActif) {
        $scopeConditions[] = "actif = 1";
    }

    $stmtSecretary = $db->prepare("SELECT $secretarySql FROM utilisateurs WHERE " . implode(' AND ', $scopeConditions) . " LIMIT 1");
    $stmtSecretary->execute([':id' => $secretaire_id]);
    $secretary = $stmtSecretary->fetch(PDO::FETCH_ASSOC);

    if (!$secretary) {
        header('Location: login.php');
        exit();
    }

    if (empty($secretary['hopital_id'])) {
        $blockingError = "Ce compte secrétaire n'est rattaché à aucun hôpital.";
    } elseif (empty($secretary['secteur_id'])) {
        $blockingError = "Ce compte secrétaire n'est rattaché à aucun secteur. L'Admin local doit choisir un secteur pour ce compte.";
    } else {
        $hopital_id = (int) $secretary['hopital_id'];
        $secteur_id = (int) $secretary['secteur_id'];
        $_SESSION['hopital_id'] = $hopital_id;
        $_SESSION['secteur_id'] = $secteur_id;
        $secretaireNom = $secretary['nom'] ?: $secretaireNom;

        if (table_exists($db, 'hopital') && column_exists($db, 'hopital', 'nom')) {
            $stmtHopital = $db->prepare("SELECT nom FROM hopital WHERE id = :id LIMIT 1");
            $stmtHopital->execute([':id' => $hopital_id]);
            $foundHopital = $stmtHopital->fetchColumn();
            if ($foundHopital) {
                $hopitalNom = $foundHopital;
            } else {
                $hopitalNom = 'Hôpital #' . $hopital_id;
            }
        }

        if ($hasSecteursTable && column_exists($db, 'secteurs', 'nom')) {
            $stmtSecteur = $db->prepare("SELECT nom FROM secteurs WHERE id = :id AND hopital_id = :hid LIMIT 1");
            $stmtSecteur->execute([
                ':id' => $secteur_id,
                ':hid' => $hopital_id,
            ]);
            $foundSecteur = $stmtSecteur->fetchColumn();
            if ($foundSecteur) {
                $secteurNom = $foundSecteur;
            } else {
                $secteurNom = 'Secteur #' . $secteur_id;
            }
        } else {
            $secteurNom = 'Secteur #' . $secteur_id;
        }
    }
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

if (!$blockingError && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedToken = $_POST['csrf_token'] ?? '';
    if (!hash_equals($csrfToken, $postedToken)) {
        set_flash('Session expirée. Rechargez la page puis réessayez.', 'danger');
        redirect_tab('rdv');
    }

    $action = $_POST['action'] ?? '';

    try {
        if ($action === 'update_statut_medecin') {
            $mid = (int) ($_POST['medecin_id'] ?? 0);
            $statut = strtoupper(trim((string) ($_POST['statut'] ?? 'DISPONIBLE')));

            if (!in_array($statut, ['DISPONIBLE', 'INDISPONIBLE', 'URGENCE'], true) || $mid <= 0) {
                set_flash('Statut médecin invalide.', 'danger');
                redirect_tab('medecins');
            }

            if (!$hasStatutDispo) {
                set_flash('La colonne utilisateurs.statut_dispo est manquante.', 'danger');
                redirect_tab('medecins');
            }

            if (!doctor_belongs_to_secretary_scope($db, $mid, $hopital_id, $secteur_id, $hasActif, $hasVerification)) {
                set_flash('Action refusée : ce médecin ne fait pas partie de votre secteur.', 'danger');
                redirect_tab('medecins');
            }

            $stmt = $db->prepare("\n                UPDATE utilisateurs\n                SET statut_dispo = :statut\n                WHERE id = :id\n                  AND role = 'MEDECIN'\n                  AND hopital_id = :hopital_id\n                  AND secteur_id = :secteur_id\n            ");
            $stmt->execute([
                ':statut' => $statut,
                ':id' => $mid,
                ':hopital_id' => $hopital_id,
                ':secteur_id' => $secteur_id,
            ]);

            set_flash('Statut médecin mis à jour.', 'success');
            redirect_tab('medecins');
        }

        if ($action === 'valider_rdv') {
            $rdvId = (int) ($_POST['rdv_id'] ?? 0);
            $newStatus = ($_POST['statut_rdv'] ?? '') === 'VALIDE' ? 'VALIDE' : 'ANNULE';

            if ($rdvId <= 0) {
                set_flash('Rendez-vous invalide.', 'danger');
                redirect_tab('rdv');
            }

            $stmtRdv = $db->prepare("\n                SELECT r.id, r.patient_id, r.medecin_id\n                FROM rendez_vous r\n                JOIN utilisateurs m ON r.medecin_id = m.id\n                WHERE r.id = :rdv_id\n                  AND m.role = 'MEDECIN'\n                  AND m.hopital_id = :hopital_id\n                  AND m.secteur_id = :secteur_id\n                LIMIT 1\n            ");
            $stmtRdv->execute([
                ':rdv_id' => $rdvId,
                ':hopital_id' => $hopital_id,
                ':secteur_id' => $secteur_id,
            ]);
            $rdv = $stmtRdv->fetch(PDO::FETCH_ASSOC);

            if (!$rdv) {
                set_flash('Action refusée : ce rendez-vous ne dépend pas de votre secteur.', 'danger');
                redirect_tab('rdv');
            }

            $updates = ["statut = :statut"];
            $params = [
                ':statut' => $newStatus,
                ':rdv_id' => $rdvId,
            ];

            if ($hasValidatedBy) {
                $updates[] = "validated_by = :validated_by";
                $params[':validated_by'] = $secretaire_id;
            }
            if ($hasRdvHopitalId) {
                $updates[] = "hopital_id = :hopital_id_update";
                $params[':hopital_id_update'] = $hopital_id;
            }
            if ($hasRdvSecteurId) {
                $updates[] = "secteur_id = :secteur_id_update";
                $params[':secteur_id_update'] = $secteur_id;
            }

            $stmtUpdate = $db->prepare("UPDATE rendez_vous SET " . implode(', ', $updates) . " WHERE id = :rdv_id");
            $stmtUpdate->execute($params);

            $patientId = (int) ($rdv['patient_id'] ?? 0);
            if ($newStatus === 'VALIDE') {
                notify_patient($db, $patientId, 'Votre rendez-vous a été accepté par le secrétariat.', 'RENDEZ_VOUS_ACCEPTE');
                set_flash('Rendez-vous validé. Le patient a été notifié.', 'success');
            } else {
                notify_patient($db, $patientId, 'Votre rendez-vous a été refusé par le secrétariat.', 'RENDEZ_VOUS_REFUSE');
                set_flash('Rendez-vous refusé. Le patient a été notifié.', 'warning');
            }

            redirect_tab('rdv');
        }

        if ($action === 'generer_disponibilites') {
            $doctorId = (int) ($_POST['medecin_id'] ?? 0);
            $date = trim((string) ($_POST['date'] ?? ''));
            $start = trim((string) ($_POST['heure_debut'] ?? ''));
            $end = trim((string) ($_POST['heure_fin'] ?? ''));
            $duration = (int) ($_POST['duree'] ?? 30);

            if ($doctorId <= 0 || $date === '' || $start === '' || $end === '' || !in_array($duration, [15, 20, 30, 45, 60], true)) {
                set_flash('Données de disponibilité invalides.', 'danger');
                redirect_tab('disponibilites');
            }

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                set_flash('Date invalide.', 'danger');
                redirect_tab('disponibilites');
            }

            if (!doctor_belongs_to_secretary_scope($db, $doctorId, $hopital_id, $secteur_id, $hasActif, $hasVerification)) {
                set_flash('Action refusée : vous ne pouvez générer des créneaux que pour les médecins de votre secteur.', 'danger');
                redirect_tab('disponibilites');
            }

            $slots = generate_time_slots($date, $start, $end, $duration);
            if (empty($slots)) {
                set_flash('Impossible de générer les créneaux. Vérifiez les heures de début/fin.', 'danger');
                redirect_tab('disponibilites');
            }

            $created = 0;
            foreach ($slots as $slot) {
                if (insert_availability_slot($db, $dispoMeta, $doctorId, $hopital_id, $secteur_id, $date, $slot['heure_debut'], $slot['heure_fin'])) {
                    $created++;
                }
            }

            if ($created > 0) {
                set_flash($created . ' créneau(x) généré(s). Les doublons éventuels ont été ignorés.', 'success');
            } else {
                set_flash('Aucun nouveau créneau généré : les créneaux existent peut-être déjà.', 'warning');
            }

            redirect_tab('disponibilites');
        }

        if ($action === 'supprimer_disponibilite') {
            $slotId = (int) ($_POST['disponibilite_id'] ?? 0);
            if ($slotId <= 0) {
                set_flash('Créneau invalide.', 'danger');
                redirect_tab('disponibilites');
            }

            $conditions = [
                "d.id = :slot_id",
                "m.role = 'MEDECIN'",
                "m.hopital_id = :hopital_id",
                "m.secteur_id = :secteur_id"
            ];

            $params = [
                ':slot_id' => $slotId,
                ':hopital_id' => $hopital_id,
                ':secteur_id' => $secteur_id,
            ];

            if ($dispoMeta['has_hopital_id']) {
                $conditions[] = "(d.hopital_id = :hopital_id OR d.hopital_id IS NULL)";
            }
            if ($dispoMeta['has_secteur_id']) {
                $conditions[] = "(d.secteur_id = :secteur_id OR d.secteur_id IS NULL)";
            }

            $stmtCheck = $db->prepare("\n                SELECT d.id\n                FROM disponibilites d\n                JOIN utilisateurs m ON d.medecin_id = m.id\n                WHERE " . implode(' AND ', $conditions) . "\n                LIMIT 1\n            ");
            $stmtCheck->execute($params);

            if (!$stmtCheck->fetchColumn()) {
                set_flash('Action refusée : ce créneau ne fait pas partie de votre secteur.', 'danger');
                redirect_tab('disponibilites');
            }

            $stmtDelete = $db->prepare("DELETE FROM disponibilites WHERE id = :id");
            $stmtDelete->execute([':id' => $slotId]);
            set_flash('Créneau supprimé.', 'success');
            redirect_tab('disponibilites');
        }
    } catch (PDOException $e) {
        set_flash('Une erreur est survenue pendant l’action.', 'danger');
        redirect_tab('rdv');
    }
}

$flashMessage = $_SESSION['flash_message'] ?? '';
$flashType = $_SESSION['flash_type'] ?? 'success';
unset($_SESSION['flash_message'], $_SESSION['flash_type']);

$activeTab = $_GET['tab'] ?? 'rdv';
if (!in_array($activeTab, ['rdv', 'medecins', 'disponibilites'], true)) {
    $activeTab = 'rdv';
}

$medecins = [];
$rdvs_attente = [];
$disponibilites = [];
$kpi_attente = 0;
$kpi_medecins = 0;
$kpi_disponibles = 0;
$kpi_slots = 0;

if (!$blockingError) {
    $doctorSelect = ['id', 'nom', 'email', 'hopital_id', 'secteur_id'];
    if ($hasSpecialite) $doctorSelect[] = 'specialite';
    if ($hasPoste) $doctorSelect[] = 'poste';
    if ($hasStatutDispo) $doctorSelect[] = 'statut_dispo';

    $doctorConditions = [
        "role = 'MEDECIN'",
        "hopital_id = :hopital_id",
        "secteur_id = :secteur_id"
    ];
    if ($hasActif) {
        $doctorConditions[] = "actif = 1";
    }
    if ($hasVerification) {
        $doctorConditions[] = "(verification_status IS NULL OR verification_status = 'APPROVED')";
    }

    $doctorSql = '`' . implode('`, `', $doctorSelect) . '`';
    $stmtDoctors = $db->prepare("\n        SELECT $doctorSql\n        FROM utilisateurs\n        WHERE " . implode(' AND ', $doctorConditions) . "\n        ORDER BY " . ($hasStatutDispo ? "FIELD(statut_dispo, 'URGENCE', 'INDISPONIBLE', 'DISPONIBLE'), " : "") . "nom ASC\n    ");
    $stmtDoctors->execute([
        ':hopital_id' => $hopital_id,
        ':secteur_id' => $secteur_id,
    ]);
    $medecins = $stmtDoctors->fetchAll(PDO::FETCH_ASSOC);
    $kpi_medecins = count($medecins);
    foreach ($medecins as $m) {
        if (strtoupper((string) ($m['statut_dispo'] ?? '')) === 'DISPONIBLE') {
            $kpi_disponibles++;
        }
    }

    $heureFinSelect = $hasRdvHeureFin ? ', r.heure_fin' : ', NULL AS heure_fin';
    $telephoneSelect = $hasTelephone ? ', p.telephone AS patient_tel' : ', NULL AS patient_tel';
    $specialiteSelect = $hasSpecialite ? ', m.specialite' : ', NULL AS specialite';

    $stmtRdv = $db->prepare("\n        SELECT\n            r.id,\n            r.date,\n            r.heure_debut\n            $heureFinSelect,\n            r.statut,\n            r.emergency_case,\n            p.nom AS patient_nom\n            $telephoneSelect,\n            m.nom AS medecin_nom\n            $specialiteSelect\n        FROM rendez_vous r\n        JOIN utilisateurs p ON r.patient_id = p.id\n        JOIN utilisateurs m ON r.medecin_id = m.id\n        WHERE r.statut = 'EN_ATTENTE'\n          AND m.hopital_id = :hopital_id\n          AND m.secteur_id = :secteur_id\n        ORDER BY r.emergency_case DESC, r.date ASC, r.heure_debut ASC\n        LIMIT 50\n    ");
    $stmtRdv->execute([
        ':hopital_id' => $hopital_id,
        ':secteur_id' => $secteur_id,
    ]);
    $rdvs_attente = $stmtRdv->fetchAll(PDO::FETCH_ASSOC);
    $kpi_attente = count($rdvs_attente);

    $dateCol = $dispoMeta['date_col'];
    $heureFinDispoSelect = $dispoMeta['has_heure_fin'] ? ', d.heure_fin' : ', NULL AS heure_fin';
    $statutDispoSelect = $dispoMeta['has_statut'] ? ', d.statut' : ", 'DISPONIBLE' AS statut";
    $specialiteDispoSelect = $hasSpecialite ? ', m.specialite' : ', NULL AS specialite';

    $dispoConditions = [
        "m.role = 'MEDECIN'",
        "m.hopital_id = :hopital_id",
        "m.secteur_id = :secteur_id"
    ];

    if ($dispoMeta['has_hopital_id']) {
        $dispoConditions[] = "(d.hopital_id = :hopital_id OR d.hopital_id IS NULL)";
    }
    if ($dispoMeta['has_secteur_id']) {
        $dispoConditions[] = "(d.secteur_id = :secteur_id OR d.secteur_id IS NULL)";
    }

    $stmtDispo = $db->prepare("\n        SELECT\n            d.id,\n            d.medecin_id,\n            d.`$dateCol` AS date_dispo,\n            d.heure_debut\n            $heureFinDispoSelect\n            $statutDispoSelect,\n            m.nom AS medecin_nom\n            $specialiteDispoSelect\n        FROM disponibilites d\n        JOIN utilisateurs m ON d.medecin_id = m.id\n        WHERE " . implode(' AND ', $dispoConditions) . "\n          AND d.`$dateCol` >= CURDATE()\n        ORDER BY d.`$dateCol` ASC, d.heure_debut ASC\n        LIMIT 80\n    ");
    $stmtDispo->execute([
        ':hopital_id' => $hopital_id,
        ':secteur_id' => $secteur_id,
    ]);
    $disponibilites = $stmtDispo->fetchAll(PDO::FETCH_ASSOC);
    $kpi_slots = count($disponibilites);
}

$initiales = initials_from_name($secretaireNom);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Secrétariat | Sahtek</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<link rel="stylesheet" href="sante-tunisie.css">
<style>
*, *::before, *::after { box-sizing: border-box; }
:root {
  --mint: #2dd4bf;
  --navy: #0b3b5f;
  --orange: #f59e0b;
  --red: #dc2626;
  --sidebar: 280px;
  --topbar: 76px;
  --glass: rgba(255,255,255,0.72);
}
body {
  font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  background: linear-gradient(135deg, #e8f8f5 0%, #f0f7ff 50%, #fef9ee 100%);
  min-height: 100vh;
  color: var(--navy);
  overflow-x: hidden;
}
.bg-blobs { position: fixed; inset: 0; z-index: 0; pointer-events: none; overflow: hidden; }
@keyframes floatBlob {
  0% { transform: translate(0, 0) scale(1); }
  50% { transform: translate(24px, -28px) scale(1.06); }
  100% { transform: translate(-18px, 22px) scale(.96); }
}
.blob { position: absolute; border-radius: 50%; filter: blur(85px); opacity: .24; animation: floatBlob 15s ease-in-out infinite alternate; }
.blob-1 { width: 500px; height: 500px; background: var(--mint); top: -150px; left: -100px; }
.blob-2 { width: 430px; height: 430px; background: var(--orange); bottom: -120px; right: -100px; animation-duration: 20s; }
#sb {
  position: fixed; top: 18px; left: 18px; bottom: 18px; width: var(--sidebar); z-index: 200;
  background: var(--glass); backdrop-filter: blur(22px); -webkit-backdrop-filter: blur(22px);
  border: 1px solid rgba(255,255,255,.82); border-radius: 28px; box-shadow: 0 22px 70px rgba(11,59,95,.12);
  display: flex; flex-direction: column; padding: 22px 0;
}
.sb-brand { display:flex; align-items:center; gap:10px; padding:0 22px 20px; font-size:1.22rem; font-weight:800; color:var(--navy); text-decoration:none; }
.sb-brand i { color:var(--mint); font-size:1.45rem; }
.sb-profile { display:flex; align-items:center; gap:12px; margin:0 16px 18px; padding:12px; background:rgba(255,255,255,.56); border:1px solid rgba(255,255,255,.8); border-radius:18px; }
.sb-avatar { width:46px; height:46px; border-radius:16px; background:linear-gradient(135deg,var(--orange),var(--navy)); color:white; font-weight:800; display:flex; align-items:center; justify-content:center; }
.sb-name { font-size:.9rem; font-weight:800; color:var(--navy); }
.sb-role { font-size:.73rem; color:#64748b; }
.scope-box { margin:0 16px 18px; padding:12px; border-radius:18px; background:rgba(45,212,191,.12); border:1px solid rgba(45,212,191,.24); font-size:.78rem; color:#0f766e; }
.sb-nav { flex:1; padding:0 10px; }
.sb-link { display:flex; align-items:center; gap:10px; padding:11px 14px; border-radius:15px; font-size:.9rem; font-weight:650; color:#4b6584; text-decoration:none; margin-bottom:5px; transition:.2s; border:0; background:transparent; width:100%; text-align:left; cursor:pointer; }
.sb-link:hover, .sb-link.on { background:rgba(45,212,191,.14); color:var(--navy); transform:translateX(4px); }
.badge-rdv { margin-left:auto; background:var(--red); color:white; border-radius:20px; font-size:.68rem; padding:2px 8px; }
.sb-footer { padding:16px 16px 0; border-top:1px solid rgba(11,59,95,.07); }
.sb-logout { display:flex; align-items:center; gap:8px; padding:11px 14px; border-radius:15px; color:var(--red); text-decoration:none; font-weight:650; transition:.2s; }
.sb-logout:hover { background:rgba(220,38,38,.08); transform:translateX(4px); }
#topbar { position:fixed; top:18px; left:calc(var(--sidebar) + 38px); right:18px; height:var(--topbar); z-index:100; background:var(--glass); backdrop-filter:blur(22px); border:1px solid rgba(255,255,255,.82); border-radius:24px; box-shadow:0 18px 50px rgba(11,59,95,.09); display:flex; align-items:center; justify-content:space-between; padding:0 24px; }
#main { margin-left:calc(var(--sidebar) + 38px); padding:calc(var(--topbar) + 48px) 24px 42px; min-height:100vh; position:relative; z-index:1; }
.card-glass { background:rgba(255,255,255,.68); backdrop-filter:blur(18px); border:1px solid rgba(255,255,255,.82); border-radius:22px; box-shadow:0 14px 42px rgba(11,59,95,.08); padding:22px; transition:.24s; }
.card-glass:hover { transform:translateY(-3px); box-shadow:0 18px 52px rgba(11,59,95,.12); }
.kpi-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:16px; margin-bottom:24px; }
.kpi { text-align:center; padding:20px; }
.kpi-icon { font-size:1.75rem; margin-bottom:8px; }
.kpi-val { font-size:2.1rem; font-weight:800; line-height:1; }
.kpi-lbl { font-size:.8rem; color:#64748b; margin-top:4px; font-weight:600; }
.section { display:none; }
.section.on { display:block; animation:fadeSlideUp .45s ease forwards; }
@keyframes fadeSlideUp { from { opacity:0; transform:translateY(16px); } to { opacity:1; transform:translateY(0); } }
.rdv-table { width:100%; border-collapse:collapse; }
.rdv-table th { font-size:.78rem; color:#94a3b8; padding:0 12px 10px; text-align:left; text-transform:uppercase; letter-spacing:.04em; }
.rdv-table td { padding:13px 12px; font-size:.88rem; border-bottom:1px solid rgba(11,59,95,.06); }
.rdv-table tr:hover td { background:rgba(255,255,255,.48); }
.rdv-table tr.urg td { border-left:4px solid var(--red); background:rgba(220,38,38,.035); }
.btn-ok, .btn-no, .btn-main { border:0; border-radius:999px; padding:7px 14px; font-size:.82rem; font-weight:750; cursor:pointer; transition:.2s; }
.btn-ok { background:rgba(45,212,191,.16); color:#0d9488; }
.btn-no { background:rgba(220,38,38,.12); color:var(--red); }
.btn-main { background:var(--navy); color:white; }
.btn-ok:hover, .btn-no:hover, .btn-main:hover { transform:translateY(-1px); filter:brightness(.96); }
.med-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(270px,1fr)); gap:14px; }
.med-card, .slot-card { background:rgba(255,255,255,.62); border:1px solid rgba(11,59,95,.08); border-radius:18px; padding:15px; transition:.2s; }
.med-card:hover, .slot-card:hover { transform:translateY(-2px); background:rgba(255,255,255,.8); }
.badge-dispo, .badge-indispo, .badge-urgence { border-radius:999px; padding:4px 11px; font-size:.74rem; font-weight:750; white-space:nowrap; }
.badge-dispo { background:rgba(45,212,191,.16); color:#0d9488; }
.badge-indispo { background:rgba(245,158,11,.16); color:#b45309; }
.badge-urgence { background:rgba(220,38,38,.12); color:var(--red); }
.form-control, .form-select { border-radius:13px; border:1px solid rgba(11,59,95,.12); font-size:.9rem; }
.form-control:focus, .form-select:focus { border-color:var(--mint); box-shadow:0 0 0 3px rgba(45,212,191,.20); }
.config-error { border-left:5px solid var(--red); }
@media(max-width:992px) {
  #sb { position:relative; top:auto; left:auto; bottom:auto; width:auto; margin:16px; }
  #topbar { position:sticky; top:12px; left:auto; right:auto; margin:0 16px; }
  #main { margin-left:0; padding:24px 16px 36px; }
  .kpi-grid { grid-template-columns:repeat(2,1fr); }
}
@media(max-width:576px) { .kpi-grid { grid-template-columns:1fr; } }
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
</div>

<nav id="sb">
  <a class="sb-brand" href="secretaire_dashboard.php">
    <i class="bi bi-heart-pulse-fill"></i> Sahtek
  </a>

  <div class="sb-profile">
    <div class="sb-avatar"><?= e($initiales) ?></div>
    <div>
      <div class="sb-name"><?= e($secretaireNom) ?></div>
      <div class="sb-role">Secrétariat médical</div>
    </div>
  </div>

  <div class="scope-box">
    <div class="fw-bold mb-1"><i class="bi bi-shield-lock-fill me-1"></i> Portée autorisée</div>
    <div><?= e($hopitalNom) ?></div>
    <div><?= e($secteurNom) ?></div>
  </div>

  <nav class="sb-nav">
    <button class="sb-link <?= $activeTab === 'rdv' ? 'on' : '' ?>" onclick="goTab('rdv',this)" type="button" id="sbl-rdv">
      <i class="bi bi-calendar-check"></i> RDV en attente
      <?php if ($kpi_attente > 0): ?><span class="badge-rdv"><?= e($kpi_attente) ?></span><?php endif; ?>
    </button>
    <button class="sb-link <?= $activeTab === 'medecins' ? 'on' : '' ?>" onclick="goTab('medecins',this)" type="button" id="sbl-medecins">
      <i class="bi bi-person-badge"></i> Statut médecins
    </button>
    <button class="sb-link <?= $activeTab === 'disponibilites' ? 'on' : '' ?>" onclick="goTab('disponibilites',this)" type="button" id="sbl-disponibilites">
      <i class="bi bi-clock-history"></i> Disponibilités
    </button>
  </nav>

  <div class="sb-footer">
    <a class="sb-logout" href="logout.php"><i class="bi bi-box-arrow-right"></i> Déconnexion</a>
  </div>
</nav>

<header id="topbar">
  <div>
    <h5 class="mb-0 fw-bold"><i class="bi bi-hospital me-2"></i>Tour de contrôle — Secrétariat</h5>
    <small class="text-muted">Gestion des rendez-vous et disponibilités de votre secteur uniquement</small>
  </div>
  <span class="badge bg-white text-muted border px-3 py-2 rounded-pill shadow-sm">
    <i class="bi bi-megaphone text-danger me-1"></i> Actualités : Admin local
  </span>
</header>

<main id="main">
  <?php if ($flashMessage): ?>
    <div class="alert alert-<?= e($flashType) ?> rounded-4 mb-4 shadow-sm" role="alert">
      <?= e($flashMessage) ?>
    </div>
  <?php endif; ?>

  <?php if ($blockingError): ?>
    <div class="card-glass config-error">
      <h4 class="fw-bold text-danger mb-2"><i class="bi bi-shield-exclamation me-2"></i>Espace indisponible</h4>
      <p class="mb-0">Cet espace doit être finalisé avant utilisation. Contactez l'administrateur technique.</p>
    </div>
  <?php else: ?>
    <section class="kpi-grid">
      <div class="card-glass kpi">
        <div class="kpi-icon" style="color:var(--red);"><i class="bi bi-hourglass-split"></i></div>
        <div class="kpi-val" style="color:var(--red);"><?= e($kpi_attente) ?></div>
        <div class="kpi-lbl">RDV en attente</div>
      </div>
      <div class="card-glass kpi">
        <div class="kpi-icon" style="color:var(--navy);"><i class="bi bi-person-badge"></i></div>
        <div class="kpi-val"><?= e($kpi_medecins) ?></div>
        <div class="kpi-lbl">Médecins du secteur</div>
      </div>
      <div class="card-glass kpi">
        <div class="kpi-icon" style="color:var(--mint);"><i class="bi bi-check-circle"></i></div>
        <div class="kpi-val" style="color:var(--mint);"><?= e($kpi_disponibles) ?></div>
        <div class="kpi-lbl">Médecins disponibles</div>
      </div>
      <div class="card-glass kpi">
        <div class="kpi-icon" style="color:var(--orange);"><i class="bi bi-clock-history"></i></div>
        <div class="kpi-val" style="color:var(--orange);"><?= e($kpi_slots) ?></div>
        <div class="kpi-lbl">Créneaux à venir</div>
      </div>
    </section>

    <section id="sec-rdv" class="section <?= $activeTab === 'rdv' ? 'on' : '' ?>">
      <div class="card-glass">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <h5 class="fw-bold mb-1"><i class="bi bi-calendar-check me-2" style="color:var(--mint);"></i>Rendez-vous en attente</h5>
            <small class="text-muted">Uniquement les rendez-vous des médecins de votre hôpital et de votre secteur.</small>
          </div>
          <span class="badge bg-danger rounded-pill px-3 py-2"><?= e($kpi_attente) ?> en attente</span>
        </div>

        <?php if (empty($rdvs_attente)): ?>
          <div class="text-center text-muted py-5">
            <i class="bi bi-check-circle fs-1 d-block mb-2" style="color:var(--mint);"></i>
            Aucun rendez-vous en attente dans votre secteur.
          </div>
        <?php else: ?>
          <div style="overflow-x:auto;">
            <table class="rdv-table">
              <thead>
                <tr>
                  <th>Patient</th>
                  <th>Médecin</th>
                  <th>Date & heure</th>
                  <th>Priorité</th>
                  <th style="text-align:right;">Action</th>
                </tr>
              </thead>
              <tbody>
              <?php foreach ($rdvs_attente as $r): ?>
                <tr class="<?= !empty($r['emergency_case']) ? 'urg' : '' ?>">
                  <td>
                    <strong><?= e($r['patient_nom']) ?></strong>
                    <?php if (!empty($r['patient_tel'])): ?>
                      <br><small class="text-muted"><?= e($r['patient_tel']) ?></small>
                    <?php endif; ?>
                  </td>
                  <td>
                    <strong><?= e(doctor_display_name($r['medecin_nom'])) ?></strong>
                    <br><small class="text-muted"><?= e($r['specialite'] ?? $secteurNom) ?></small>
                  </td>
                  <td>
                    <span class="badge bg-white text-dark border rounded-pill px-3 py-2">
                      <?= e(date('d/m/Y', strtotime($r['date']))) ?>
                      · <?= e(substr((string) $r['heure_debut'], 0, 5)) ?>
                      <?php if (!empty($r['heure_fin'])): ?> - <?= e(substr((string) $r['heure_fin'], 0, 5)) ?><?php endif; ?>
                    </span>
                  </td>
                  <td>
                    <?php if (!empty($r['emergency_case'])): ?>
                      <span class="badge bg-danger rounded-pill px-3 py-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>Urgence</span>
                    <?php else: ?>
                      <span class="badge bg-light text-muted border rounded-pill px-3 py-2">Standard</span>
                    <?php endif; ?>
                  </td>
                  <td style="text-align:right; white-space:nowrap;">
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                      <input type="hidden" name="action" value="valider_rdv">
                      <input type="hidden" name="rdv_id" value="<?= e($r['id']) ?>">
                      <input type="hidden" name="statut_rdv" value="VALIDE">
                      <button type="submit" class="btn-ok"><i class="bi bi-check-lg"></i> Valider</button>
                    </form>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                      <input type="hidden" name="action" value="valider_rdv">
                      <input type="hidden" name="rdv_id" value="<?= e($r['id']) ?>">
                      <input type="hidden" name="statut_rdv" value="ANNULE">
                      <button type="submit" class="btn-no"><i class="bi bi-x-lg"></i> Refuser</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section id="sec-medecins" class="section <?= $activeTab === 'medecins' ? 'on' : '' ?>">
      <div class="card-glass">
        <div class="mb-3">
          <h5 class="fw-bold mb-1"><i class="bi bi-person-badge me-2" style="color:var(--mint);"></i>Statut des médecins</h5>
          <small class="text-muted">Vous pouvez modifier uniquement le statut des médecins du secteur <?= e($secteurNom) ?>.</small>
        </div>

        <?php if (empty($medecins)): ?>
          <div class="text-center text-muted py-5">Aucun médecin actif et approuvé dans votre secteur.</div>
        <?php else: ?>
          <div class="med-grid">
          <?php foreach ($medecins as $med): ?>
            <?php $status = $med['statut_dispo'] ?? 'DISPONIBLE'; ?>
            <article class="med-card">
              <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                <div>
                  <div class="fw-bold"><?= e(doctor_display_name($med['nom'])) ?></div>
                  <small class="text-muted"><?= e($med['specialite'] ?? $secteurNom) ?></small>
                </div>
                <span class="<?= e(status_badge_class($status)) ?>"><?= e(status_label($status)) ?></span>
              </div>
              <form method="POST" class="d-flex gap-2 align-items-center">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" value="update_statut_medecin">
                <input type="hidden" name="medecin_id" value="<?= e($med['id']) ?>">
                <select name="statut" class="form-select form-select-sm">
                  <option value="DISPONIBLE" <?= strtoupper((string) $status) === 'DISPONIBLE' ? 'selected' : '' ?>>Disponible</option>
                  <option value="INDISPONIBLE" <?= strtoupper((string) $status) === 'INDISPONIBLE' ? 'selected' : '' ?>>Indisponible</option>
                  <option value="URGENCE" <?= strtoupper((string) $status) === 'URGENCE' ? 'selected' : '' ?>>En Urgence</option>
                </select>
                <button type="submit" class="btn-main">Enregistrer</button>
              </form>
            </article>
          <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section id="sec-disponibilites" class="section <?= $activeTab === 'disponibilites' ? 'on' : '' ?>">
      <div class="row g-4">
        <div class="col-lg-5">
          <div class="card-glass h-100">
            <h5 class="fw-bold mb-1"><i class="bi bi-clock-history me-2" style="color:var(--mint);"></i>Générer les disponibilités</h5>
            <p class="text-muted small mb-4">Sélectionnez un médecin de votre secteur, une date et une plage horaire.</p>

            <form method="POST" class="row g-3">
              <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
              <input type="hidden" name="action" value="generer_disponibilites">

              <div class="col-12">
                <label class="form-label fw-semibold">Médecin</label>
                <select name="medecin_id" class="form-select" required>
                  <option value="">Choisir un médecin</option>
                  <?php foreach ($medecins as $med): ?>
                    <option value="<?= e($med['id']) ?>"><?= e(doctor_display_name($med['nom'])) ?> — <?= e($med['specialite'] ?? $secteurNom) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Date</label>
                <input type="date" name="date" class="form-control" min="<?= e(date('Y-m-d')) ?>" required>
              </div>

              <div class="col-md-6">
                <label class="form-label fw-semibold">Début</label>
                <input type="time" name="heure_debut" class="form-control" required>
              </div>

              <div class="col-md-6">
                <label class="form-label fw-semibold">Fin</label>
                <input type="time" name="heure_fin" class="form-control" required>
              </div>

              <div class="col-12">
                <label class="form-label fw-semibold">Durée des créneaux</label>
                <select name="duree" class="form-select" required>
                  <option value="15">15 minutes</option>
                  <option value="20">20 minutes</option>
                  <option value="30" selected>30 minutes</option>
                  <option value="45">45 minutes</option>
                  <option value="60">60 minutes</option>
                </select>
              </div>

              <div class="col-12">
                <button type="submit" class="btn btn-primary rounded-pill px-4 w-100 fw-bold">
                  <i class="bi bi-magic me-1"></i> Générer les créneaux
                </button>
              </div>
            </form>
          </div>
        </div>

        <div class="col-lg-7">
          <div class="card-glass h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
              <div>
                <h5 class="fw-bold mb-1"><i class="bi bi-list-check me-2" style="color:var(--mint);"></i>Créneaux à venir</h5>
                <small class="text-muted">Créneaux des médecins de votre secteur.</small>
              </div>
              <span class="badge bg-white text-muted border rounded-pill px-3 py-2"><?= e($kpi_slots) ?> créneau(x)</span>
            </div>

            <?php if (empty($disponibilites)): ?>
              <div class="text-center text-muted py-5">Aucun créneau futur pour votre secteur.</div>
            <?php else: ?>
              <div class="row g-3">
              <?php foreach ($disponibilites as $slot): ?>
                <div class="col-md-6">
                  <article class="slot-card">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                      <div>
                        <div class="fw-bold"><?= e(doctor_display_name($slot['medecin_nom'])) ?></div>
                        <small class="text-muted"><?= e($slot['specialite'] ?? $secteurNom) ?></small>
                      </div>
                      <span class="badge bg-light text-muted border rounded-pill"><?= e($slot['statut'] ?? 'DISPONIBLE') ?></span>
                    </div>
                    <div class="mt-3 d-flex justify-content-between align-items-center gap-2">
                      <div>
                        <div class="fw-semibold"><i class="bi bi-calendar3 me-1"></i><?= e(date('d/m/Y', strtotime($slot['date_dispo']))) ?></div>
                        <small class="text-muted"><i class="bi bi-clock me-1"></i><?= e(substr((string) $slot['heure_debut'], 0, 5)) ?><?php if (!empty($slot['heure_fin'])): ?> - <?= e(substr((string) $slot['heure_fin'], 0, 5)) ?><?php endif; ?></small>
                      </div>
                      <form method="POST" onsubmit="return confirm('Supprimer ce créneau ?');">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="supprimer_disponibilite">
                        <input type="hidden" name="disponibilite_id" value="<?= e($slot['id']) ?>">
                        <button type="submit" class="btn btn-sm btn-light text-danger rounded-circle" style="width:36px;height:36px;"><i class="bi bi-trash3-fill"></i></button>
                      </form>
                    </div>
                  </article>
                </div>
              <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>
  <?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="sahtek-transition.js"></script>
<script>
function goTab(name, sbBtn) {
    document.querySelectorAll('.section').forEach(function(section) {
        section.classList.remove('on');
    });

    var targetSection = document.getElementById('sec-' + name);
    if (targetSection) {
        targetSection.classList.add('on');
    }

    document.querySelectorAll('.sb-link').forEach(function(btn) {
        btn.classList.remove('on');
    });
    if (sbBtn) {
        sbBtn.classList.add('on');
    } else {
        var targetSb = document.getElementById('sbl-' + name);
        if (targetSb) {
            targetSb.classList.add('on');
        }
    }

    if (window.history.replaceState) {
        var url = new URL(window.location.href);
        url.searchParams.set('tab', name);
        window.history.replaceState({}, '', url.toString());
    }
}

setTimeout(function () {
    document.querySelectorAll('.alert').forEach(function (alertEl) {
        var instance = bootstrap.Alert.getOrCreateInstance(alertEl);
        if (instance && !alertEl.classList.contains('alert-warning')) {
            instance.close();
        }
    });
}, 4500);
</script>
</body>
</html>
