<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use Exception;
use SahtekTests\Support\DatabaseTestCase;

final class AuthAndUserTest extends DatabaseTestCase
{
    public function testConnectUserSuccess(): void
    {
        $user = \ConnectUser($this->db, ['email' => 'patient@test.local', 'password' => 'Patient123']);

        $this->assertIsArray($user);
        $this->assertSame('PATIENT', $user['role']);
    }

    public function testConnectUserWrongPassword(): void
    {
        $this->assertFalse(\ConnectUser($this->db, ['email' => 'patient@test.local', 'password' => 'bad-password']));
    }

    public function testConnectUserUnknownEmail(): void
    {
        $this->assertFalse(\ConnectUser($this->db, ['email' => 'unknown@test.local', 'password' => 'Patient123']));
    }

    public function testAddMedecinSuccess(): void
    {
        $result = \AddMedecin($this->db, [
            'nom' => 'Dr New',
            'email' => 'new.doctor@test.local',
            'password' => 'Doctor123',
            'specialite' => 'Dermatologie',
            'poste' => 'Specialiste',
        ]);

        $this->assertTrue($result);
        $row = $this->db->query("SELECT role, specialite, mot_de_passe FROM utilisateurs WHERE email = 'new.doctor@test.local'")->fetch();
        $this->assertSame('MEDECIN', $row['role']);
        $this->assertSame('Dermatologie', $row['specialite']);
        $this->assertTrue(password_verify('Doctor123', $row['mot_de_passe']));
    }

    public function testAddMedecinDuplicateEmail(): void
    {
        $result = \AddMedecin($this->db, [
            'nom' => 'Duplicate',
            'email' => 'cardio@test.local',
            'password' => 'Doctor123',
        ]);

        $this->assertSame('email_exists', $result);
    }

    public function testGetAllUsersAndSearchUsers(): void
    {
        $all = \getAllUsers($this->db);
        $found = \searchUsers($this->db, 'cardio');

        $this->assertCount(4, $all);
        $this->assertCount(1, $found);
        $this->assertSame('Dr Cardio', $found[0]->nom);
    }

    public function testStatsAndRendezVousQueries(): void
    {
        $stats = \getStats($this->db);
        $patientRdv = \getRdvPatient($this->db, 1);
        $doctorRdv = \getRdvMedecin($this->db, 2);
        $user = \getUserById($this->db, 3);

        $this->assertSame(4, (int) $stats['total']);
        $this->assertSame(2, (int) $stats['medecins']);
        $this->assertSame(1, (int) $stats['patients']);
        $this->assertSame(2, (int) $stats['rdv']);
        $this->assertCount(2, $patientRdv);
        $this->assertCount(2, $doctorRdv);
        $this->assertSame('admin@test.local', $user['email']);
    }

    public function testPatientRegisterHashesPasswordAndGetters(): void
    {
        $id = \Patient::register($this->db, 'Leila Ben Ali', 'leila@test.local', '55555555', 'Secret123');
        $patient = \Patient::getById($this->db, (int) $id);
        $byEmail = \Patient::getByEmail($this->db, 'leila@test.local');
        $stored = $this->db->query("SELECT mot_de_passe FROM utilisateurs WHERE email = 'leila@test.local'")->fetchColumn();

        $this->assertInstanceOf(\Patient::class, $patient);
        $this->assertInstanceOf(\Patient::class, $byEmail);
        $this->assertSame('Leila Ben Ali', $patient->getNomComplet());
        $this->assertSame('Leila', $patient->getPrenom());
        $this->assertSame('Ben Ali', $patient->getNomFamille());
        $this->assertSame('55555555', $patient->getTelephone());
        $this->assertNotSame('Secret123', $stored);
        $this->assertTrue(password_verify('Secret123', $stored));
    }

    public function testPatientGetByIdRejectsDoctor(): void
    {
        $this->assertNull(\Patient::getById($this->db, 2));
    }

    public function testPatientUpdateProfile(): void
    {
        $patient = \Patient::getById($this->db, 1);

        $this->assertTrue($patient->updateProfile($this->db, 'Patient Updated', '99999999'));
        $this->assertSame('Patient Updated', $patient->getNomComplet());
        $this->assertSame('99999999', $this->db->query('SELECT telephone FROM utilisateurs WHERE id = 1')->fetchColumn());
    }

    public function testPatientChangePasswordSuccess(): void
    {
        $patient = \Patient::getById($this->db, 1);

        $this->assertTrue($patient->changePassword($this->db, 'Patient123', 'NewSecret123'));
        $stored = $this->db->query('SELECT mot_de_passe FROM utilisateurs WHERE id = 1')->fetchColumn();
        $this->assertTrue(password_verify('NewSecret123', $stored));
    }

    public function testPatientChangePasswordWrongCurrent(): void
    {
        $patient = \Patient::getById($this->db, 1);

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Mot de passe actuel incorrect.');
        $patient->changePassword($this->db, 'wrong', 'NewSecret123');
    }

    public function testUtilisateurAndAdminStats(): void
    {
        $user = new \Utilisateur('Nom Test', 'mail@test.local', 'pwd', 'PATIENT');
        $admin = new \Admin('Admin Local', 'admin.local@test', 'pwd');
        $stats = \Admin::getStats($this->db);

        $this->assertSame('Nom Test', $user->nom);
        $this->assertSame('PATIENT', $user->role);
        $this->assertSame('ADMIN', $admin->role);
        $this->assertSame(4, (int) $stats['total']);
    }
}
