<?php
/**
 * controller/bfs_availability_api.php
 *
 * JSON endpoint to test/use BFS availability after Gemini recommends
 * a specialty and region.
 */

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once '../config/database.php';
require_once __DIR__ . '/bfs_availability.php';

try {
    $raw = file_get_contents('php://input');
    $json = json_decode($raw ?: '', true);
    $input = is_array($json) ? $json : $_POST;

    $filters = [
        'specialite' => $input['specialite'] ?? $input['specialty'] ?? '',
        'region' => $input['region'] ?? '',
        'hopital_id' => $input['hopital_id'] ?? null,
        'secteur_id' => $input['secteur_id'] ?? null,
        'max_days' => $input['max_days'] ?? 30,
        'slot_minutes' => $input['slot_minutes'] ?? 30,
    ];

    $result = sahtek_bfs_find_first_availability($db, $filters);
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'found' => false,
        'algorithm' => 'BFS',
        'error' => $e->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
}
