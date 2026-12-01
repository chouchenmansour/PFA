<?php
declare(strict_types=1);

namespace SahtekTests\Unit;

use SahtekTests\Support\DatabaseTestCase;

final class MedicalWorkflowTest extends DatabaseTestCase
{
    public function testDisponibiliteSaveExisteGetByMedecinAndDelete(): void
    {
        $slot = new \Disponibilite(2, date('Y-m-d', strtotime('+2 days')), '14:00:00', '15:00:00', 2);

        $this->assertTrue($slot->save($this->db));
        $this->assertTrue(\Disponibilite::existe($this->db, 2, date('Y-m-d', strtotime('+2 days')), '14:00:00', '15:00:00'));

        $slots = \Disponibilite::getByMedecin($this->db, 2);
        $this->assertGreaterThanOrEqual(3, count($slots));

        $newId = (int) $this->db->query("
            SELECT id
            FROM disponibilites
            WHERE medecin_id = 2
              AND date = DATE_ADD(CURDATE(), INTERVAL 2 DAY)
              AND heure_debut = '14:00:00'
            LIMIT 1
        ")->fetchColumn();
        $this->assertTrue(\Disponibilite::delete($this->db, $newId, 2));
        $this->assertFalse(\Disponibilite::existe($this->db, 2, date('Y-m-d', strtotime('+2 days')), '14:00:00', '15:00:00'));
    }

    public function testDeleteDisponibiliteWrongDoctorDoesNotRemoveSlot(): void
    {
        $this->assertTrue(\Disponibilite::delete($this->db, 1, 4));
        $this->assertSame(1, (int) $this->db->query('SELECT COUNT(*) FROM disponibilites WHERE id = 1')->fetchColumn());
    }

    public function testRendezVousAvailabilityScenarios(): void
    {
        $today = date('Y-m-d');
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        $this->assertFalse(\RendezVous::estHeureDisponible($this->db, 2, $today, '09:00:00'));
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 2, $today, '09:30:00'));
        $this->assertTrue(\RendezVous::estHeureDisponible($this->db, 2, $tomorrow, '08:00:00'));
    }

    public function testNotificationGeneratedUnread(): void
    {
        $this->assertTrue(\Notification::genererNotification(
            $this->db,
            1,
            'Votre rendez-vous a ete accepte.',
            'RENDEZ_VOUS_ACCEPTE'
        ));

        $notification = $this->db->query('SELECT utilisateur_id, message, type, lu FROM notifications ORDER BY id DESC LIMIT 1')->fetch();
        $this->assertSame(1, (int) $notification['utilisateur_id']);
        $this->assertSame('RENDEZ_VOUS_ACCEPTE', $notification['type']);
        $this->assertSame(0, (int) $notification['lu']);
    }

    public function testMedecinInfosAndUpcomingAppointments(): void
    {
        $infos = \Medecin::getInfos($this->db, 2);
        $appointments = \Medecin::getProchainsRendezVous($this->db, 2);
        $missing = \Medecin::getInfos($this->db, 1);

        $this->assertSame('Dr Cardio', $infos['nom']);
        $this->assertSame('Cardiologie', $infos['specialite_nom']);
        $this->assertSame('Hopital Test', $infos['hopital_nom']);
        $this->assertCount(1, $appointments);
        $this->assertSame('Patient Test', $appointments[0]['patient_nom']);
        $this->assertFalse($missing);
    }
}
