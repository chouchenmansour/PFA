<?php
class Medecin {
    public static function getInfos($cnx, $medecin_id) {
        $req = $cnx->prepare("
            SELECT u.*, u.specialite AS specialite_nom, h.nom AS hopital_nom
            FROM utilisateurs u
            LEFT JOIN hopital h ON u.hopital_id = h.id
            WHERE u.id = :id AND u.role = 'MEDECIN'
        ");
        $req->execute([':id' => $medecin_id]);
        return $req->fetch(PDO::FETCH_ASSOC);
    }

    public static function getProchainsRendezVous($cnx, $medecin_id) {
        $req = $cnx->prepare("
            SELECT r.*, u.nom AS patient_nom, u.telephone AS patient_telephone
            FROM rendez_vous r
            JOIN utilisateurs u ON r.patient_id = u.id
            WHERE r.medecin_id = :mid
              AND r.date >= CURDATE()
              AND UPPER(r.statut) IN ('EN_ATTENTE', 'VALIDE')
            ORDER BY r.date ASC, r.heure_debut ASC
            LIMIT 20
        ");
        $req->execute([':mid' => $medecin_id]);
        return $req->fetchAll(PDO::FETCH_ASSOC);
    }
}
?>
