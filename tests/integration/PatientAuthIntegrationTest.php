<?php
declare(strict_types=1);

namespace SahtekTests\Integration;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario I-AUTH : parcours inscription patient puis connexion
 */
final class PatientAuthIntegrationTest extends DatabaseTestCase
{
    public function testRegisterThenConnectPatient(): void
    {
        $email = 'integration.patient@test.local';

        $id = \Patient::register($this->db, 'Integration Patient', $email, '06000000', 'Pass1234!');
        $this->assertGreaterThan(0, (int) $id);

        $connected = \ConnectUser($this->db, ['email' => $email, 'password' => 'Pass1234!']);
        $this->assertIsArray($connected);
        $this->assertSame('PATIENT', $connected['role']);
        $this->assertSame('Integration Patient', $connected['nom']);
    }

    public function testPatientCannotConnectWithWrongPasswordAfterRegister(): void
    {
        $email = 'wrong.pwd@test.local';
        \Patient::register($this->db, 'Wrong Pwd', $email, '06000001', 'Correct1!');

        $this->assertFalse(\ConnectUser($this->db, ['email' => $email, 'password' => 'Bad!']));
    }
}
