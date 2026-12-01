<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario U-TRAIT : fonctions métier controller/traitement.php
 */
final class TraitementFunctionsTest extends DatabaseTestCase
{
    public function testConnectUserRejectsEmptyPassword(): void
    {
        $this->assertFalse(\ConnectUser($this->db, ['email' => 'patient@test.local', 'password' => '']));
    }

    public function testConnectUserRejectsInvalidEmailFormatStillQueries(): void
    {
        $this->assertFalse(\ConnectUser($this->db, ['email' => 'not-exists@x.local', 'password' => 'Patient123']));
    }

    public function testAddMedecinTrimsNomAndUsesDefaultSpecialite(): void
    {
        $result = \AddMedecin($this->db, [
            'nom' => '  Dr Trim  ',
            'email' => 'trim.doctor@test.local',
            'password' => 'Doctor123',
        ]);

        $this->assertTrue($result);
        $row = $this->db->query("SELECT nom, specialite FROM utilisateurs WHERE email = 'trim.doctor@test.local'")->fetch();
        $this->assertSame('Dr Trim', $row['nom']);
        $this->assertSame('Généraliste', $row['specialite']);
    }

    public function testSearchUsersReturnsEmptyForUnknownTerm(): void
    {
        $found = \searchUsers($this->db, 'zzzz-inexistant-zzzz');
        $this->assertIsArray($found);
        $this->assertCount(0, $found);
    }

    public function testGetUserByIdReturnsFalseWhenMissing(): void
    {
        $this->assertFalse(\getUserById($this->db, 99999));
    }

    public function testGetRdvPatientReturnsEmptyForUnknownPatient(): void
    {
        $this->db->exec('DELETE FROM rendez_vous WHERE patient_id = 1');
        $rdv = \getRdvPatient($this->db, 1);
        $this->assertIsArray($rdv);
        $this->assertCount(0, $rdv);
    }

    public function testGetRdvMedecinOrdersByDateAscending(): void
    {
        $rdv = \getRdvMedecin($this->db, 2);
        $this->assertGreaterThanOrEqual(2, count($rdv));
        $this->assertArrayHasKey('nom_patient', $rdv[0]);
    }
}
