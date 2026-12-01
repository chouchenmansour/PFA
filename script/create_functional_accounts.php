<?php
declare(strict_types=1);

$db = new PDO(
    'mysql:host=127.0.0.1;port=3307;dbname=sahtek;charset=utf8mb4',
    'root',
    '',
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$emails = [
    'functional.patient@sahtek.test',
    'functional.admin@sahtek.test',
    'functional.doctor@sahtek.test',
    'functional.secretary@sahtek.test',
    'functional.pending.doctor@sahtek.test',
];

$placeholders = implode(',', array_fill(0, count($emails), '?'));
$db->prepare("DELETE FROM utilisateurs WHERE email IN ($placeholders)")->execute($emails);

$stmt = $db->prepare("
    INSERT INTO utilisateurs
        (nom, email, mot_de_passe, role, telephone, specialite, poste, hopital_id, secteur_id, statut_dispo, actif, verification_status)
    VALUES
        (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$password = password_hash('Test12345', PASSWORD_DEFAULT);

$users = [
    ['Functional Patient', 'functional.patient@sahtek.test', 'PATIENT', '90000001', null, null, null, null, 'DISPONIBLE', 1, null],
    ['Functional Admin', 'functional.admin@sahtek.test', 'ADMIN', '90000002', null, 'Admin local', 1, null, 'DISPONIBLE', 1, null],
    ['Functional Doctor', 'functional.doctor@sahtek.test', 'MEDECIN', '90000003', 'Cardiologie', 'Medecin test', 1, 1, 'DISPONIBLE', 1, 'APPROVED'],
    ['Functional Secretary', 'functional.secretary@sahtek.test', 'SECRETAIRE', '90000004', null, 'Secretaire test', 1, 1, 'DISPONIBLE', 1, null],
    ['Functional Pending Doctor', 'functional.pending.doctor@sahtek.test', 'MEDECIN', '90000005', 'Cardiologie', 'Pending test', 1, 1, 'INDISPONIBLE', 0, 'PENDING'],
];

foreach ($users as $user) {
    $stmt->execute([
        $user[0],
        $user[1],
        $password,
        $user[2],
        $user[3],
        $user[4],
        $user[5],
        $user[6],
        $user[7],
        $user[8],
        $user[9],
        $user[10],
    ]);
}

echo "Functional accounts ready. Password: Test12345" . PHP_EOL;
