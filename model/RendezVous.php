<?php
class RendezVous {
    public static function estHeureDisponible($cnx, $medecin_id, $date, $heure_debut) {
        $stmt = $cnx->prepare("SELECT COUNT(*) FROM rendez_vous WHERE medecin_id = :medecin_id AND date = :date AND heure_debut = :heure AND statut NOT IN ('ANNULE', 'TERMINE')");
        $stmt->execute([
            ':medecin_id' => $medecin_id,
            ':date' => $date,
            ':heure' => $heure_debut
        ]);
        return $stmt->fetchColumn() == 0;
    }
}
?>
