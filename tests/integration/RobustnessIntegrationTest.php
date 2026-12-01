<?php
declare(strict_types=1);

namespace SahtekTests\Integration;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario I-ROB : robustesse entrées et cas limites métier
 */
final class RobustnessIntegrationTest extends DatabaseTestCase
{
    public function testSearchUsersWithSpecialCharactersDoesNotCrash(): void
    {
        $result = \searchUsers($this->db, "%_'");
        $this->assertIsArray($result);
    }

    public function testConnectUserWithVeryLongPasswordFailsSafely(): void
    {
        $long = str_repeat('x', 5000);
        $this->assertFalse(\ConnectUser($this->db, ['email' => 'patient@test.local', 'password' => $long]));
    }

    public function testPatientRegisterWithUtf8Name(): void
    {
        $email = 'utf8.patient@test.local';
        $id = \Patient::register($this->db, 'Léïla Ben Ali', $email, '07070707', 'Utf8Pass!');

        $patient = \Patient::getByEmail($this->db, $email);
        $this->assertInstanceOf(\Patient::class, $patient);
        $this->assertSame('Léïla Ben Ali', $patient->getNomComplet());
        $this->assertSame('Léïla', $patient->getPrenom());
    }

    public function testDisponibiliteExisteWithInvalidDateReturnsFalse(): void
    {
        $this->assertFalse(\Disponibilite::existe($this->db, 2, '0000-00-00', '08:00:00', '09:00:00'));
    }
}
