<?php
session_start();

require_once '../config/database.php';

header('Content-Type: application/json; charset=utf-8');

/**
 * Optional BFS module.
 * Put bfs_availability.php in:
 * controller/bfs_availability.php
 */
$bfsFile = __DIR__ . '/bfs_availability.php';
if (file_exists($bfsFile)) {
    require_once $bfsFile;
}

/**
 * Basic HTML escaping.
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Check whether a DB column exists.
 */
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

/**
 * Normalize text for simple matching.
 */
function normalize_text_for_match(string $value): string
{
    $value = mb_strtolower(trim($value), 'UTF-8');

    $value = strtr($value, [
        'à' => 'a', 'â' => 'a', 'ä' => 'a',
        'ç' => 'c',
        'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o',
        'ù' => 'u', 'û' => 'u', 'ü' => 'u',
    ]);

    return preg_replace('/[^a-z0-9]+/u', ' ', $value);
}

/**
 * Extract plain text from Gemini-style chat history.
 */
function flatten_chat_history(array $chatHistory): string
{
    $texts = [];

    foreach ($chatHistory as $entry) {
        if (isset($entry['parts']) && is_array($entry['parts'])) {
            foreach ($entry['parts'] as $part) {
                if (isset($part['text'])) {
                    $texts[] = (string) $part['text'];
                }
            }
        } elseif (isset($entry['text'])) {
            $texts[] = (string) $entry['text'];
        } elseif (isset($entry['message'])) {
            $texts[] = (string) $entry['message'];
        }
    }

    return trim(implode("\n", $texts));
}

/**
 * Extract the latest user message.
 */
function latest_user_message(array $chatHistory): string
{
    for ($i = count($chatHistory) - 1; $i >= 0; $i--) {
        $entry = $chatHistory[$i];

        $role = strtolower((string) ($entry['role'] ?? ''));

        if ($role !== '' && $role !== 'user') {
            continue;
        }

        if (isset($entry['parts']) && is_array($entry['parts'])) {
            $texts = [];

            foreach ($entry['parts'] as $part) {
                if (isset($part['text'])) {
                    $texts[] = (string) $part['text'];
                }
            }

            $message = trim(implode(' ', $texts));
            if ($message !== '') {
                return $message;
            }
        }

        if (!empty($entry['text'])) {
            return trim((string) $entry['text']);
        }

        if (!empty($entry['message'])) {
            return trim((string) $entry['message']);
        }
    }

    return flatten_chat_history($chatHistory);
}

/**
 * Extract the hidden BFS machine block from Gemini reply.
 * Expected format:
 * [[SAHTEK_BFS:{"specialite":"Cardiologie","region":"Tunis","urgence_vitale":false}]]
 */
function extract_bfs_metadata_from_reply(string &$reply): array
{
    $metadata = [
        'specialite' => null,
        'region' => null,
        'urgence_vitale' => false,
    ];

    if (preg_match('/\[\[SAHTEK_BFS:(.*?)\]\]/s', $reply, $matches)) {
        $json = trim($matches[1]);
        $decoded = json_decode($json, true);

        if (is_array($decoded)) {
            $metadata['specialite'] = $decoded['specialite'] ?? null;
            $metadata['region'] = $decoded['region'] ?? null;
            $metadata['urgence_vitale'] = !empty($decoded['urgence_vitale']);
        }

        $reply = trim(str_replace($matches[0], '', $reply));
    }

    return $metadata;
}

/**
 * Fallback specialty detection if Gemini does not return metadata.
 */
function detect_specialite_fallback(PDO $db, string $text): ?string
{
    $normalizedText = normalize_text_for_match($text);

    try {
        $stmt = $db->query("
            SELECT DISTINCT specialite
            FROM utilisateurs
            WHERE role = 'MEDECIN'
              AND specialite IS NOT NULL
              AND TRIM(specialite) <> ''
            ORDER BY specialite ASC
        ");

        $specialites = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (PDOException $e) {
        $specialites = [];
    }

    foreach ($specialites as $specialite) {
        $normalizedSpecialite = normalize_text_for_match((string) $specialite);

        if ($normalizedSpecialite !== '' && str_contains($normalizedText, $normalizedSpecialite)) {
            return (string) $specialite;
        }
    }

    $rules = [
        'Cardiologie' => [
            'coeur', 'cardiaque', 'poitrine', 'thoracique', 'palpitation', 'tension', 'hypertension'
        ],
        'Neurologie' => [
            'migraine', 'tete', 'convulsion', 'epilepsie', 'vertige', 'avc', 'engourdissement'
        ],
        'Pédiatrie' => [
            'enfant', 'bebe', 'nourrisson', 'pediatrie'
        ],
        'Dermatologie' => [
            'peau', 'bouton', 'eruption', 'demangeaison', 'eczema', 'allergie cutanee'
        ],
        'Gynécologie' => [
            'grossesse', 'regles', 'uterus', 'gynecologie', 'douleur pelvienne'
        ],
        'Orthopédie' => [
            'os', 'fracture', 'genou', 'epaule', 'dos', 'articulation', 'orthopedie'
        ],
        'Ophtalmologie' => [
            'oeil', 'yeux', 'vision', 'vue', 'ophtalmologie'
        ],
        'Psychiatrie' => [
            'anxiete', 'depression', 'panique', 'stress', 'psychiatrie'
        ],
        'Généraliste' => [
            'fievre', 'toux', 'fatigue', 'douleur', 'generaliste'
        ],
    ];

    foreach ($rules as $specialite => $keywords) {
        foreach ($keywords as $keyword) {
            if (str_contains($normalizedText, normalize_text_for_match($keyword))) {
                return $specialite;
            }
        }
    }

    return null;
}

/**
 * Fallback region detection using the real hopital.region values.
 */
function detect_region_fallback(PDO $db, string $text): ?string
{
    $normalizedText = normalize_text_for_match($text);

    try {
        $stmt = $db->query("
            SELECT DISTINCT region
            FROM hopital
            WHERE region IS NOT NULL
              AND TRIM(region) <> ''
            ORDER BY region ASC
        ");

        $regions = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    } catch (PDOException $e) {
        $regions = [];
    }

    foreach ($regions as $region) {
        $normalizedRegion = normalize_text_for_match((string) $region);

        if ($normalizedRegion !== '' && str_contains($normalizedText, $normalizedRegion)) {
            return (string) $region;
        }
    }

    return null;
}

/**
 * Format BFS result into an HTML card appended to Gemini reply.
 */
function render_bfs_result_html(array $bfsResult): string
{
    if (empty($bfsResult['found'])) {
        $visitedDays = isset($bfsResult['visited_days']) ? (int) $bfsResult['visited_days'] : 0;

        return "
            <div class='mt-3 p-3 rounded-4 border bg-light'>
                <strong><i class='bi bi-calendar2-x me-1'></i> Disponibilités :</strong><br>
                Aucun créneau disponible trouvé pour le moment.
            </div>
        ";
    }

    $slot = $bfsResult['slot'] ?? [];

    $medecinId = (int) ($slot['medecin_id'] ?? 0);
    $date = (string) ($slot['date'] ?? '');
    $heureDebut = (string) ($slot['heure_debut'] ?? '');
    $disponibiliteId = (int) ($slot['disponibilite_id'] ?? 0);

    $bookingParams = http_build_query([
        'medecin_id' => $medecinId,
        'date' => $date,
        'heure' => $heureDebut,
        'disponibilite_id' => $disponibiliteId,
        'source' => 'bfs'
    ]);

    $bookingUrl = 'rendezvous.php?' . $bookingParams;

    $visitedDays = isset($bfsResult['visited_days']) ? (int) $bfsResult['visited_days'] : 0;
    $visitedBlocks = isset($bfsResult['visited_availability_blocks']) ? (int) $bfsResult['visited_availability_blocks'] : 0;
    $visitedSlots = isset($bfsResult['visited_slots']) ? (int) $bfsResult['visited_slots'] : 0;

    $dateLabel = $date !== '' ? date('d/m/Y', strtotime($date)) : 'Date non définie';
    $heureLabel = $heureDebut !== '' ? substr($heureDebut, 0, 5) : '--:--';

    if (!empty($slot['heure_fin'])) {
        $heureLabel .= ' - ' . substr((string) $slot['heure_fin'], 0, 5);
    }

    return "
        <div class='mt-3 p-3 rounded-4 border' style='background:rgba(45,212,191,0.10);border-color:rgba(45,212,191,0.35)!important;'>
            <div class='d-flex align-items-start gap-2'>
                <div style='font-size:1.4rem;color:#0d9488;'>
                    <i class='bi bi-calendar2-check-fill'></i>
                </div>
                <div class='w-100'>
                    <strong style='color:#0b3b5f;'>Premier créneau disponible</strong>
                    <div class='small text-muted mb-2'>
                        Ce créneau est le plus proche selon les disponibilités publiées.
                    </div>

                    <div class='p-2 rounded-3 bg-white border mb-2'>
                        <div><strong>Médecin :</strong> " . e($slot['medecin_nom'] ?? 'Médecin') . "</div>
                        <div><strong>Spécialité :</strong> " . e($slot['specialite'] ?? 'Non spécifiée') . "</div>
                        <div><strong>Hôpital :</strong> " . e($slot['hopital_nom'] ?? 'Hôpital public') . "</div>
                        <div><strong>Région :</strong> " . e($slot['region'] ?? 'Non spécifiée') . "</div>
                        <div><strong>Date :</strong> " . e($dateLabel) . "</div>
                        <div><strong>Heure :</strong> " . e($heureLabel) . "</div>
                    </div>

                    <div class='d-flex flex-wrap align-items-center justify-content-end gap-2'>
                        <a href='" . e($bookingUrl) . "' class='btn btn-sm btn-primary rounded-pill px-3'>
                            Réserver ce créneau
                        </a>
                    </div>
                </div>
            </div>
        </div>
    ";
}

/**
 * Build available doctors context for Gemini.
 */
function build_doctors_context(PDO $db): string
{
    $hasActif = column_exists($db, 'utilisateurs', 'actif');
    $hasVerification = column_exists($db, 'utilisateurs', 'verification_status');

    $conditions = [
        "u.role = 'MEDECIN'"
    ];

    if ($hasActif) {
        $conditions[] = "u.actif = 1";
    }

    if ($hasVerification) {
        $conditions[] = "(u.verification_status IS NULL OR u.verification_status = 'APPROVED')";
    }

    $whereSql = implode(' AND ', $conditions);

    $context = "LISTE DES MÉDECINS DES HÔPITAUX PUBLICS DISPONIBLES :\n";

    try {
        $query = "
            SELECT
                u.id,
                u.nom,
                u.specialite,
                u.hopital_id,
                h.region,
                h.nom AS nom_hopital
            FROM utilisateurs u
            LEFT JOIN hopital h ON u.hopital_id = h.id
            WHERE $whereSql
            ORDER BY h.region ASC, u.specialite ASC, u.nom ASC
        ";

        $stmt = $db->query($query);
        $doctors = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        if (empty($doctors)) {
            return $context . "Aucun médecin actif trouvé dans la base.\n";
        }

        foreach ($doctors as $doc) {
            $region = $doc['region'] ?? 'Non spécifiée';
            $hopital = $doc['nom_hopital'] ?? 'Hôpital non assigné';

            $context .= "- " . $doc['nom'] .
                " | Spécialité: " . ($doc['specialite'] ?? 'Non spécifiée') .
                " | Région: " . $region .
                " | Établissement: " . $hopital . "\n";
        }
    } catch (PDOException $e) {
        $context .= "Erreur technique lors de la récupération des médecins.\n";
    }

    return $context;
}

/**
 * Run BFS availability search if possible.
 */
function run_bfs_if_possible(PDO $db, ?string $specialite, ?string $region): ?array
{
    if (!$specialite) {
        return null;
    }

    if (!function_exists('sahtek_bfs_find_first_availability')) {
        return [
            'found' => false,
            'algorithm' => 'BFS',
            'message' => "Le module BFS n'est pas chargé. Vérifiez controller/bfs_availability.php."
        ];
    }

    try {
        return sahtek_bfs_find_first_availability($db, [
            'specialite'   => $specialite,
            'region'       => $region,
            'hopital_id'   => null,
            'secteur_id'   => null,
            'max_days'     => 30,
            'slot_minutes' => 30
        ]);
    } catch (Throwable $e) {
        return [
            'found' => false,
            'algorithm' => 'BFS',
            'message' => 'Erreur technique BFS: ' . $e->getMessage()
        ];
    }
}

/**
 * Get conversation history from frontend.
 */
$data = json_decode(file_get_contents('php://input'), true);
$chat_history = $data['history'] ?? [];

if (empty($chat_history) || !is_array($chat_history)) {
    echo json_encode([
        'reply' => "Je n'ai pas compris votre message."
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

$conversationText = flatten_chat_history($chat_history);
$latestMessage = latest_user_message($chat_history);

/**
 * Doctors context for Gemini.
 */
$doctors_context = build_doctors_context($db);

/**
 * Gemini system prompt.
 */
$system_instruction = "Tu es l'assistant médical virtuel de Sahtek, la plateforme officielle du réseau des hôpitaux publics en Tunisie.

Ton rôle :
1. Analyser les symptômes du patient avec empathie.
2. Orienter vers une spécialité médicale ou un médecin disponible dans les hôpitaux publics.
3. Demander la région du patient si elle n'est pas claire.
4. Ne jamais donner un diagnostic définitif.
5. Ne jamais recommander de clinique privée ou cabinet privé.
6. Pour chaque médecin recommandé, afficher obligatoirement le nom de l'hôpital public où il exerce.
7. En cas d'urgence vitale probable, dire immédiatement d'appeler le SAMU 190 ou d'aller aux urgences de l'hôpital public le plus proche.

Très important :
- Tu ne dois PAS inventer les disponibilités horaires.
- Les disponibilités sont calculées par un algorithme BFS côté serveur après ta réponse.
- Tu dois seulement identifier la spécialité médicale la plus appropriée et la région si elle est mentionnée.

Format machine obligatoire :
À la toute fin de ta réponse, ajoute exactement une ligne invisible pour le serveur avec ce format :
[[SAHTEK_BFS:{\"specialite\":\"Cardiologie\",\"region\":\"Tunis\",\"urgence_vitale\":false}]]

Règles du bloc SAHTEK_BFS :
- specialite doit être une spécialité existante dans la liste si possible.
- region doit être la région mentionnée par le patient, ou null si inconnue.
- urgence_vitale doit être true si le patient décrit une urgence vitale probable.
- Si aucune spécialité n'est identifiable, mets specialite à null.
- N'ajoute aucun autre texte dans ce bloc.

" . $doctors_context;

/**
 * Gemini API.
 * Put your key here or load it from environment.
 */

$api_key = ''; // Example: getenv('GEMINI_API_KEY')
$url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=' . urlencode($api_key);

$payload = [
    "system_instruction" => [
        "parts" => [
            ["text" => $system_instruction]
        ]
    ],
    "contents" => $chat_history
];

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE));
curl_setopt($ch, CURLOPT_TIMEOUT, 45);

// XAMPP localhost SSL workaround
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

$response = curl_exec($ch);

if (curl_errno($ch)) {
    $error_msg = curl_error($ch);

    echo json_encode([
        'reply' => "<strong class='text-danger'>Erreur Réseau cURL:</strong> " . e($error_msg)
    ], JSON_UNESCAPED_UNICODE);

    curl_close($ch);
    exit();
}

curl_close($ch);

$response_data = json_decode($response, true);

$bot_reply = "Désolé, je rencontre un problème de connexion avec mon serveur IA.";

if (isset($response_data['candidates'][0]['content']['parts'][0]['text'])) {
    $bot_reply = $response_data['candidates'][0]['content']['parts'][0]['text'];
} elseif (isset($response_data['error'])) {
    $bot_reply = "<strong class='text-danger'>Erreur API Gemini:</strong> " . e($response_data['error']['message'] ?? 'Erreur inconnue');
}

/**
 * Extract Gemini BFS metadata before formatting HTML.
 */
$bfsMetadata = extract_bfs_metadata_from_reply($bot_reply);

$specialite = $bfsMetadata['specialite'] ?? null;
$region = $bfsMetadata['region'] ?? null;
$urgenceVitale = !empty($bfsMetadata['urgence_vitale']);

/**
 * Fallback metadata detection.
 */
if (!$specialite) {
    $specialite = detect_specialite_fallback($db, $conversationText . "\n" . strip_tags($bot_reply));
}

if (!$region) {
    $region = detect_region_fallback($db, $conversationText . "\n" . strip_tags($bot_reply));
}

/**
 * Convert Gemini markdown to safe-ish HTML.
 */
$bot_reply = e($bot_reply);
$bot_reply = preg_replace('/\*\*(.*?)\*\*/', '<strong>$1</strong>', $bot_reply);
$bot_reply = nl2br($bot_reply);

/**
 * Run BFS only if:
 * - no vital emergency
 * - a specialty was identified
 */
$bfsResult = null;

if (!$urgenceVitale && $specialite) {
    $bfsResult = run_bfs_if_possible($db, $specialite, $region);

    if ($bfsResult !== null) {
        $bot_reply .= render_bfs_result_html($bfsResult);
    }
}

/**
 * Return response to frontend.
 */
echo json_encode([
    'reply' => $bot_reply,
    'bfs' => $bfsResult,
    'bfs_input' => [
        'specialite' => $specialite,
        'region' => $region,
        'urgence_vitale' => $urgenceVitale
    ]
], JSON_UNESCAPED_UNICODE);
