<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario U-MED : modèle médecin
 */
final class MedecinModelTest extends DatabaseTestCase
{
    public function testGetInfosReturnsHopitalAndSpecialite(): void
    {
        $infos = \Medecin::getInfos($this->db, 2);

        $this->assertSame('Dr Cardio', $infos['nom']);
        $this->assertSame('Cardiologie', $infos['specialite_nom']);
        $this->assertSame('Hopital Test', $infos['hopital_nom']);
    }

    public function testGetInfosReturnsFalseForPatientId(): void
    {
        $this->assertFalse(\Medecin::getInfos($this->db, 1));
    }

    public function testGetProchainsRendezVousExcludesCancelled(): void
    {
        $appointments = \Medecin::getProchainsRendezVous($this->db, 2);
        $statuses = array_column($appointments, 'statut');

        $this->assertContains('VALIDE', $statuses);
        $this->assertNotContains('ANNULE', $statuses);
    }

    public function testGetProchainsRendezVousEmptyForDoctorWithoutFutureRdv(): void
    {
        $this->db->exec("DELETE FROM rendez_vous WHERE medecin_id = 4");
        $appointments = \Medecin::getProchainsRendezVous($this->db, 4);
        $this->assertIsArray($appointments);
        $this->assertCount(0, $appointments);
    }
}
