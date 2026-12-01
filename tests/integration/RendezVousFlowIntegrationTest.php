<?php
declare(strict_types=1);

namespace SahtekTests\Integration;

use SahtekTests\Support\DatabaseTestCase;

/**
 * Scénario I-RDV : chaîne disponibilité → conflit créneau → notification
 */
final class RendezVousFlowIntegrationTest extends DatabaseTestCase
{
    public function testBookNewSlotAfterAddingAvailability(): void
    {
        $date = date('Y-m-d', strtotime('+3 days'));
        $slot = new \Disponibilite(4, $date, '14:00:00', '16:00:00', 4);

        $this->assertTrue($slot->save($this->db));
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 4, $date, '14:00:00'));

        $this->db->prepare("
            INSERT INTO rendez_vous (patient_id, medecin_id, date, heure_debut, heure_fin, statut, hopital_id, secteur_id)
            VALUES (1, 4, :date, '14:00:00', '14:30:00', 'EN_ATTENTE', 1, 2)
        ")->execute([':date' => $date]);

        $this->assertFalse(\RendezVous::estHeureDisponible($this->db, 4, $date, '14:00:00'));
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 4, $date, '15:00:00'));
    }

    public function testNotificationAfterAppointmentValidationScenario(): void
    {
        $this->assertTrue(\Notification::genererNotification(
            $this->db,
            1,
            'Votre rendez-vous du ' . date('d/m/Y') . ' est confirmé.',
            'RENDEZ_VOUS_VALIDE'
        ));

        $last = $this->db->query("SELECT type, lu FROM notifications WHERE utilisateur_id = 1 ORDER BY id DESC LIMIT 1")->fetch();
        $this->assertSame('RENDEZ_VOUS_VALIDE', $last['type']);
        $this->assertSame(0, (int) $last['lu']);
    }

    public function testDoctorUpcomingListReflectsValidAppointmentsOnly(): void
    {
        $list = \Medecin::getProchainsRendezVous($this->db, 2);
        $this->assertNotEmpty($list);
        $this->assertSame('Patient Test', $list[0]['patient_nom']);
    }
}
