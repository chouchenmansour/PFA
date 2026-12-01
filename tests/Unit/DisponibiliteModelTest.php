<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario U-DISPO : créneaux médecin (Disponibilite)
 */
final class DisponibiliteModelTest extends DatabaseTestCase
{
    public function testConstructorStoresFields(): void
    {
        $slot = new \Disponibilite(2, '2026-12-01', '08:00:00', '09:00:00', 3);

        $this->assertSame(2, $slot->medecin_id);
        $this->assertSame('2026-12-01', $slot->date);
        $this->assertSame('08:00:00', $slot->heure_debut);
        $this->assertSame('09:00:00', $slot->heure_fin);
        $this->assertSame(3, $slot->max_rendez_vous);
    }

    public function testGetByMedecinExcludesPastDates(): void
    {
        $this->db->exec("
            INSERT INTO disponibilites (medecin_id, date, heure_debut, heure_fin, max_rendez_vous)
            VALUES (2, DATE_SUB(CURDATE(), INTERVAL 5 DAY), '08:00:00', '09:00:00', 2)
        ");

        $slots = \Disponibilite::getByMedecin($this->db, 2);
        foreach ($slots as $slot) {
            $this->assertGreaterThanOrEqual(date('Y-m-d'), $slot['date']);
        }
    }

    public function testExisteReturnsFalseForUnknownSlot(): void
    {
        $this->assertFalse(\Disponibilite::existe($this->db, 2, '2099-01-01', '00:00:00', '01:00:00'));
    }

    public function testDeleteWithWrongDoctorDoesNotRemoveSlot(): void
    {
        $this->assertTrue(\Disponibilite::delete($this->db, 1, 99));
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM disponibilites WHERE id = 1')->fetchColumn());
    }
}
