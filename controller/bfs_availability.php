<?php
/**
 * controller/bfs_availability.php
 *
 * BFS post-optimizer for Sahtek.
 * Gemini recommends a specialty/region from symptoms; this module finds the
 * earliest open availability slot using Breadth-First Search by date level.
 *
 * Real project tables used:
 * - hopital
 * - utilisateurs
 * - disponibilites
 * - rendez_vous
 */

declare(strict_types=1);

function bfs_table_exists(PDO $db, string $table): bool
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

function bfs_column_exists(PDO $db, string $table, string $column): bool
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

function bfs_normalize_text(?string $value): string
{
    $value = trim((string) $value);
    $value = mb_strtolower($value, 'UTF-8');

    $map = [
        'à'=>'a','â'=>'a','ä'=>'a','á'=>'a','ã'=>'a','å'=>'a',
        'ç'=>'c',
        'é'=>'e','è'=>'e','ê'=>'e','ë'=>'e',
        'î'=>'i','ï'=>'i','í'=>'i','ì'=>'i',
        'ô'=>'o','ö'=>'o','ó'=>'o','ò'=>'o','õ'=>'o',
        'ù'=>'u','û'=>'u','ü'=>'u','ú'=>'u',
        'ÿ'=>'y','ñ'=>'n',
    ];

    return strtr($value, $map);
}

function bfs_time_to_minutes(string $time): int
{
    $parts = explode(':', $time);
    $hours = isset($parts[0]) ? (int) $parts[0] : 0;
    $mins  = isset($parts[1]) ? (int) $parts[1] : 0;
    return ($hours * 60) + $mins;
}

function bfs_minutes_to_time(int $minutes): string
{
    $hours = intdiv($minutes, 60);
    $mins  = $minutes % 60;
    return sprintf('%02d:%02d:00', $hours, $mins);
}

function bfs_active_appointment_statuses(): array
{
    return [
        'EN_ATTENTE',
        'VALIDE',
        'VALIDEE',
        'VALIDÉ',
        'VALIDÉE',
        'CONFIRME',
        'CONFIRMEE',
        'CONFIRMÉ',
        'CONFIRMÉE',
    ];
}

function bfs_specialty_aliases(string $specialite): array
{
    $s = bfs_normalize_text($specialite);

    $aliases = [
        'cardiologie'     => ['cardiologie', 'cardio', 'cardiologue', 'coeur', 'cœur'],
        'neurologie'      => ['neurologie', 'neuro', 'neurologue'],
        'pediatrie'       => ['pediatrie', 'pédiatrie', 'pediatre', 'pédiatre'],
        'dermatologie'    => ['dermatologie', 'dermato', 'dermatologue', 'peau'],
        'gynecologie'     => ['gynecologie', 'gynécologie', 'gyneco', 'gynéco', 'gynecologue', 'gynécologue'],
        'orthopedie'      => ['orthopedie', 'orthopédie', 'ortho', 'orthopediste', 'orthopédiste'],
        'ophtalmologie'   => ['ophtalmologie', 'ophtalmo', 'ophtalmologue', 'yeux', 'oeil', 'œil'],
        'psychiatrie'     => ['psychiatrie', 'psychiatre', 'psychologie', 'psy'],
        'generaliste'     => ['generaliste', 'généraliste', 'medecin generaliste', 'médecin généraliste'],
    ];

    foreach ($aliases as $canonical => $list) {
        foreach ($list as $alias) {
            if (str_contains($s, bfs_normalize_text($alias))) {
                return array_unique(array_merge([$specialite, $canonical], $list));
            }
        }
    }

    return [$specialite];
}

function bfs_slot_has_conflict(PDO $db, int $doctorId, string $date, string $slotStart, string $slotEnd, int $slotMinutes): bool
{
    if (!bfs_table_exists($db, 'rendez_vous')) {
        return false;
    }

    $hasHeureFin = bfs_column_exists($db, 'rendez_vous', 'heure_fin');
    $statuses = bfs_active_appointment_statuses();
    $statusPlaceholders = [];
    $params = [
        ':mid' => $doctorId,
        ':date' => $date,
        ':slot_start' => $slotStart,
    ];

    foreach ($statuses as $i => $status) {
        $key = ':status' . $i;
        $statusPlaceholders[] = $key;
        $params[$key] = $status;
    }

    if ($hasHeureFin) {
        $params[':slot_end'] = $slotEnd;
        $params[':slot_seconds'] = $slotMinutes * 60;

        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE medecin_id = :mid
              AND date = :date
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut < :slot_end
              AND COALESCE(heure_fin, ADDTIME(heure_debut, SEC_TO_TIME(:slot_seconds))) > :slot_start
        ";
    } else {
        $sql = "
            SELECT COUNT(*)
            FROM rendez_vous
            WHERE medecin_id = :mid
              AND date = :date
              AND UPPER(statut) IN (" . implode(',', $statusPlaceholders) . ")
              AND heure_debut = :slot_start
        ";
    }

    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    return ((int) $stmt->fetchColumn()) > 0;
}

/**
 * BFS search for the earliest available slot.
 *
 * Filters expected from Gemini/user form:
 * - specialite: string, e.g. Cardiologie
 * - region: optional string, e.g. Tunis
 * - hopital_id: optional int
 * - secteur_id: optional int
 * - start_date: optional YYYY-MM-DD
 * - max_days: optional int, default 30
 * - slot_minutes: optional int, default 30
 */
function sahtek_bfs_find_first_availability(PDO $db, array $filters): array
{
    if (!bfs_table_exists($db, 'disponibilites')) {
        return [
            'found' => false,
            'algorithm' => 'BFS',
            'error' => "La table disponibilites est introuvable.",
        ];
    }

    $specialite = trim((string) ($filters['specialite'] ?? ''));
    $region     = trim((string) ($filters['region'] ?? ''));
    $hopitalId  = isset($filters['hopital_id']) && $filters['hopital_id'] !== '' ? (int) $filters['hopital_id'] : null;
    $secteurId  = isset($filters['secteur_id']) && $filters['secteur_id'] !== '' ? (int) $filters['secteur_id'] : null;
    $maxDays    = max(1, min(90, (int) ($filters['max_days'] ?? 30)));
    $slotMin    = max(10, min(120, (int) ($filters['slot_minutes'] ?? 30)));
    $startDate  = trim((string) ($filters['start_date'] ?? date('Y-m-d')));

    $hasUserActif        = bfs_column_exists($db, 'utilisateurs', 'actif');
    $hasVerification     = bfs_column_exists($db, 'utilisateurs', 'verification_status');
    $hasUserSecteur      = bfs_column_exists($db, 'utilisateurs', 'secteur_id');
    $hasDispoSecteur     = bfs_column_exists($db, 'disponibilites', 'secteur_id');
    $hasDispoHopital     = bfs_column_exists($db, 'disponibilites', 'hopital_id');
    $hasUserHopital      = bfs_column_exists($db, 'utilisateurs', 'hopital_id');
    $hasDoctorStatus     = bfs_column_exists($db, 'utilisateurs', 'statut_dispo');
    $hasHopitalTable     = bfs_table_exists($db, 'hopital');

    $specialtyAliases = $specialite !== '' ? bfs_specialty_aliases($specialite) : [];

    $visitedDays = 0;
    $visitedAvailabilityBlocks = 0;
    $visitedSlots = 0;

    // BFS queue: each level is one calendar day.
    $queue = [];
    for ($i = 0; $i <= $maxDays; $i++) {
        $queue[] = date('Y-m-d', strtotime($startDate . " +$i days"));
    }

    while (!empty($queue)) {
        $date = array_shift($queue);
        $visitedDays++;

        $selectSecteur = $hasUserSecteur ? ', m.secteur_id AS medecin_secteur_id' : ', NULL AS medecin_secteur_id';
        $selectDispoSecteur = $hasDispoSecteur ? ', d.secteur_id AS disponibilite_secteur_id' : ', NULL AS disponibilite_secteur_id';
        $selectHopital = $hasUserHopital ? ', m.hopital_id AS medecin_hopital_id' : ', NULL AS medecin_hopital_id';
        $selectDispoHopital = $hasDispoHopital ? ', d.hopital_id AS disponibilite_hopital_id' : ', NULL AS disponibilite_hopital_id';
        $selectDoctorStatus = $hasDoctorStatus ? ', m.statut_dispo' : ', NULL AS statut_dispo';

        $joinHopital = '';
        $selectHospitalFields = ", NULL AS hopital_nom, NULL AS region, NULL AS gouvernorat";
        if ($hasHopitalTable && ($hasUserHopital || $hasDispoHopital)) {
            $joinId = $hasDispoHopital && $hasUserHopital
                ? 'COALESCE(d.hopital_id, m.hopital_id)'
                : ($hasDispoHopital ? 'd.hopital_id' : 'm.hopital_id');
            $joinHopital = "LEFT JOIN hopital h ON h.id = $joinId";
            $selectHospitalFields = ", h.nom AS hopital_nom, h.region, h.gouvernorat";
        }

        $where = [
            "d.date = :date",
            "UPPER(d.statut) = 'DISPONIBLE'",
            "m.role = 'MEDECIN'",
        ];

        $params = [':date' => $date];

        if ($hasUserActif) {
            $where[] = "m.actif = 1";
        }

        if ($hasVerification) {
            $where[] = "(m.verification_status IS NULL OR m.verification_status = 'APPROVED')";
        }

        if ($hasDoctorStatus) {
            $where[] = "(m.statut_dispo IS NULL OR UPPER(m.statut_dispo) = 'DISPONIBLE')";
        }

        if ($specialite !== '') {
            $aliasParts = [];
            foreach ($specialtyAliases as $i => $alias) {
                $key = ':spec' . $i;
                $aliasParts[] = "m.specialite LIKE $key";
                $params[$key] = '%' . $alias . '%';
            }
            $where[] = '(' . implode(' OR ', $aliasParts) . ')';
        }

        if ($region !== '' && $hasHopitalTable) {
            $where[] = "(h.region LIKE :region OR h.gouvernorat LIKE :region)";
            $params[':region'] = '%' . $region . '%';
        }

        if ($hopitalId !== null) {
            if ($hasDispoHopital && $hasUserHopital) {
                $where[] = "COALESCE(d.hopital_id, m.hopital_id) = :hopital_id";
            } elseif ($hasDispoHopital) {
                $where[] = "d.hopital_id = :hopital_id";
            } elseif ($hasUserHopital) {
                $where[] = "m.hopital_id = :hopital_id";
            }
            $params[':hopital_id'] = $hopitalId;
        }

        if ($secteurId !== null) {
            if ($hasDispoSecteur && $hasUserSecteur) {
                $where[] = "COALESCE(d.secteur_id, m.secteur_id) = :secteur_id";
            } elseif ($hasDispoSecteur) {
                $where[] = "d.secteur_id = :secteur_id";
            } elseif ($hasUserSecteur) {
                $where[] = "m.secteur_id = :secteur_id";
            }
            $params[':secteur_id'] = $secteurId;
        }

        $sql = "
            SELECT
                d.id AS disponibilite_id,
                d.medecin_id,
                d.date,
                d.heure_debut,
                d.heure_fin,
                d.max_rendez_vous,
                d.statut,
                m.nom AS medecin_nom,
                m.specialite
                $selectDoctorStatus
                $selectHopital
                $selectDispoHopital
                $selectSecteur
                $selectDispoSecteur
                $selectHospitalFields
            FROM disponibilites d
            JOIN utilisateurs m ON m.id = d.medecin_id
            $joinHopital
            WHERE " . implode(' AND ', $where) . "
            ORDER BY d.heure_debut ASC, m.nom ASC
        ";

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $blocks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($blocks as $block) {
            $visitedAvailabilityBlocks++;

            $start = bfs_time_to_minutes((string) $block['heure_debut']);
            $end   = bfs_time_to_minutes((string) $block['heure_fin']);

            if ($end <= $start) {
                continue;
            }

            for ($slotStart = $start; $slotStart + $slotMin <= $end; $slotStart += $slotMin) {
                $slotEnd = $slotStart + $slotMin;
                $slotStartStr = bfs_minutes_to_time($slotStart);
                $slotEndStr   = bfs_minutes_to_time($slotEnd);
                $visitedSlots++;

                $doctorId = (int) $block['medecin_id'];
                if (bfs_slot_has_conflict($db, $doctorId, $date, $slotStartStr, $slotEndStr, $slotMin)) {
                    continue;
                }

                return [
                    'found' => true,
                    'algorithm' => 'BFS',
                    'why_bfs' => 'Recherche par niveaux de dates: aujourd\'hui, demain, puis les jours suivants. Le premier créneau libre trouvé est donc le plus proche.',
                    'visited_days' => $visitedDays,
                    'visited_availability_blocks' => $visitedAvailabilityBlocks,
                    'visited_slots' => $visitedSlots,
                    'input_filters' => [
                        'specialite' => $specialite,
                        'region' => $region,
                        'hopital_id' => $hopitalId,
                        'secteur_id' => $secteurId,
                        'slot_minutes' => $slotMin,
                        'max_days' => $maxDays,
                    ],
                    'slot' => [
                        'disponibilite_id' => (int) $block['disponibilite_id'],
                        'medecin_id' => $doctorId,
                        'medecin_nom' => $block['medecin_nom'],
                        'specialite' => $block['specialite'],
                        'hopital_id' => $block['disponibilite_hopital_id'] ?? $block['medecin_hopital_id'] ?? null,
                        'hopital_nom' => $block['hopital_nom'] ?? null,
                        'region' => $block['region'] ?? null,
                        'gouvernorat' => $block['gouvernorat'] ?? null,
                        'secteur_id' => $block['disponibilite_secteur_id'] ?? $block['medecin_secteur_id'] ?? null,
                        'date' => $date,
                        'heure_debut' => $slotStartStr,
                        'heure_fin' => $slotEndStr,
                    ],
                ];
            }
        }
    }

    return [
        'found' => false,
        'algorithm' => 'BFS',
        'message' => 'Aucun créneau disponible trouvé dans la période demandée.',
        'visited_days' => $visitedDays,
        'visited_availability_blocks' => $visitedAvailabilityBlocks,
        'visited_slots' => $visitedSlots,
        'input_filters' => [
            'specialite' => $specialite,
            'region' => $region,
            'hopital_id' => $hopitalId,
            'secteur_id' => $secteurId,
            'slot_minutes' => $slotMin,
            'max_days' => $maxDays,
        ],
    ];
}
