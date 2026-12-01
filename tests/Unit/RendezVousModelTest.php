<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario U-RDV : disponibilité créneaux rendez-vous
 */
final class RendezVousModelTest extends DatabaseTestCase
{
    public function testOccupiedSlotIsNotAvailable(): void
    {
        $today = date('Y-m-d');
        $this->assertFalse(\RendezVous::estHeureDisponible($this->db, 2, $today, '09:00:00'));
    }

    public function testFreeSlotInsideAvailabilityWindowIsAvailable(): void
    {
        $today = date('Y-m-d');
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 2, $today, '10:00:00'));
    }

    public function testCancelledAppointmentDoesNotBlockSlot(): void
    {
        $tomorrow = date('Y-m-d', strtotime('+1 day'));
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 2, $tomorrow, '08:00:00'));
    }

    public function testUnknownDoctorHasNoConflict(): void
    {
        $today = date('Y-m-d');
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 99, $today, '09:00:00'));
    }

    public function testFinishedStatusWouldFreeSlot(): void
    {
        $this->db->exec("
            INSERT INTO rendez_vous (patient_id, medecin_id, date, heure_debut, heure_fin, statut, hopital_id, secteur_id)
            VALUES (1, 4, CURDATE(), '11:00:00', '11:30:00', 'TERMINE', 1, 2)
        ");
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 4, date('Y-m-d'), '11:00:00'));
    }
}
