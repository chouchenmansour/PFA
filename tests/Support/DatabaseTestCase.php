<?php
declare(strict_types=1);

namespace SahtekTests\Support;

use PDO;
use PHPUnit\Framework\TestCase;

abstract class DatabaseTestCase extends TestCase
{
    protected PDO $db;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = self::connect();
        $this->resetSchema();
        $this->seedBaseData();
    }

    protected static function connect(): PDO
    {
        $host = getenv('SAHTEK_TEST_DB_HOST') ?: '127.0.0.1';
        $port = getenv('SAHTEK_TEST_DB_PORT') ?: '3307';
        $user = getenv('SAHTEK_TEST_DB_USER') ?: 'root';
        $pass = getenv('SAHTEK_TEST_DB_PASS') ?: '';
        $name = getenv('SAHTEK_TEST_DB_NAME') ?: 'sahtek_unit_test';

        $server = new PDO("mysql:host=$host;port=$port;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

        return new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }

    protected function resetSchema(): void
    {
        $this->db->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (['notifications', 'rendez_vous', 'disponibilites', 'utilisateurs', 'hopital'] as $table) {
            $this->db->exec("DROP TABLE IF EXISTS `$table`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS=1');

        $this->db->exec("
            CREATE TABLE hopital (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(255) NOT NULL,
                region VARCHAR(100) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE utilisateurs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                mot_de_passe VARCHAR(255) NOT NULL,
                role VARCHAR(30) NOT NULL,
                telephone VARCHAR(20) DEFAULT NULL,
                specialite VARCHAR(150) DEFAULT NULL,
                poste VARCHAR(150) DEFAULT NULL,
                hopital_id INT DEFAULT NULL,
                secteur_id INT DEFAULT NULL,
                statut_dispo VARCHAR(30) DEFAULT 'DISPONIBLE',
                actif TINYINT(1) DEFAULT 1,
                verification_status VARCHAR(30) DEFAULT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE disponibilites (
                id INT AUTO_INCREMENT PRIMARY KEY,
                medecin_id INT NOT NULL,
                date DATE NOT NULL,
                heure_debut TIME NOT NULL,
                heure_fin TIME NOT NULL,
                max_rendez_vous INT NOT NULL,
                hopital_id INT DEFAULT NULL,
                secteur_id INT DEFAULT NULL,
                statut VARCHAR(30) NOT NULL DEFAULT 'DISPONIBLE'
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE rendez_vous (
                id INT AUTO_INCREMENT PRIMARY KEY,
                patient_id INT NOT NULL,
                medecin_id INT NOT NULL,
                date DATE NOT NULL,
                heure_debut TIME NOT NULL,
                heure_fin TIME DEFAULT NULL,
                statut VARCHAR(30) DEFAULT 'EN_ATTENTE',
                emergency_case TINYINT(1) DEFAULT 0,
                validated_by INT DEFAULT NULL,
                hopital_id INT DEFAULT NULL,
                secteur_id INT DEFAULT NULL,
                completed_at DATETIME DEFAULT NULL,
                completed_by INT DEFAULT NULL,
                hidden_for_doctor TINYINT(1) DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE notifications (
                id INT AUTO_INCREMENT PRIMARY KEY,
                utilisateur_id INT NOT NULL,
                message TEXT NOT NULL,
                date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                lu TINYINT(1) DEFAULT 0,
                type VARCHAR(60) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    protected function seedBaseData(): void
    {
        $this->db->exec("INSERT INTO hopital (id, nom, region) VALUES (1, 'Hopital Test', 'Tunis')");

        $stmt = $this->db->prepare("
            INSERT INTO utilisateurs
                (id, nom, email, mot_de_passe, role, telephone, specialite, poste, hopital_id, secteur_id, statut_dispo, actif, verification_status)
            VALUES
                (:id, :nom, :email, :pwd, :role, :tel, :specialite, :poste, :hopital, :secteur, :statut, :actif, :verification)
        ");

        $users = [
            [1, 'Patient Test', 'patient@test.local', password_hash('Patient123', PASSWORD_DEFAULT), 'PATIENT', '11111111', null, null, null, null, 'DISPONIBLE', 1, null],
            [2, 'Dr Cardio', 'cardio@test.local', password_hash('Doctor123', PASSWORD_DEFAULT), 'MEDECIN', '22222222', 'Cardiologie', 'Chef', 1, 1, 'DISPONIBLE', 1, 'APPROVED'],
            [3, 'Admin Test', 'admin@test.local', password_hash('Admin1234', PASSWORD_DEFAULT), 'ADMIN', '33333333', null, 'Admin', 1, null, 'DISPONIBLE', 1, null],
            [4, 'Dr Neuro', 'neuro@test.local', password_hash('Doctor123', PASSWORD_DEFAULT), 'MEDECIN', '44444444', 'Neurologie', 'Specialiste', 1, 2, 'DISPONIBLE', 1, 'APPROVED'],
        ];

        foreach ($users as $user) {
            $stmt->execute([
                ':id' => $user[0],
                ':nom' => $user[1],
                ':email' => $user[2],
                ':pwd' => $user[3],
                ':role' => $user[4],
                ':tel' => $user[5],
                ':specialite' => $user[6],
                ':poste' => $user[7],
                ':hopital' => $user[8],
                ':secteur' => $user[9],
                ':statut' => $user[10],
                ':actif' => $user[11],
                ':verification' => $user[12],
            ]);
        }

        $this->db->exec("
            INSERT INTO disponibilites (id, medecin_id, date, heure_debut, heure_fin, max_rendez_vous, hopital_id, secteur_id, statut)
            VALUES
                (1, 2, CURDATE(), '09:00:00', '12:00:00', 6, 1, 1, 'DISPONIBLE'),
                (2, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:00:00', '10:00:00', 4, 1, 1, 'DISPONIBLE')
        ");

        $this->db->exec("
            INSERT INTO rendez_vous (id, patient_id, medecin_id, date, heure_debut, heure_fin, statut, hopital_id, secteur_id)
            VALUES
                (1, 1, 2, CURDATE(), '09:00:00', '09:30:00', 'VALIDE', 1, 1),
                (2, 1, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '08:00:00', '08:30:00', 'ANNULE', 1, 1)
        ");
    }
}
