<?php
class Disponibilite {
    public $id;
    public $medecin_id;
    public $date;
    public $heure_debut;
    public $heure_fin;
    public $max_rendez_vous;

    public function __construct($medecin_id, $date, $heure_debut, $heure_fin, $max_rendez_vous) {
        $this->medecin_id = $medecin_id;
        $this->date = $date;
        $this->heure_debut = $heure_debut;
        $this->heure_fin = $heure_fin;
        $this->max_rendez_vous = $max_rendez_vous;
    }

    // Sauvegarder un horaire
    public function save($cnx) {
        $req = $cnx->prepare("INSERT INTO disponibilites (medecin_id, date, heure_debut, heure_fin, max_rendez_vous) 
                              VALUES (:mid, :date, :deb, :fin, :max)");
        return $req->execute([
            ':mid' => $this->medecin_id,
            ':date' => $this->date,
            ':deb' => $this->heure_debut,
            ':fin' => $this->heure_fin,
            ':max' => $this->max_rendez_vous
        ]);
    }

    
    public static function delete($cnx, $id, $medecin_id) {
        $req = $cnx->prepare("DELETE FROM disponibilites WHERE id = :id AND medecin_id = :mid");
        return $req->execute([':id' => $id, ':mid' => $medecin_id]);
    }

    
    public static function getByMedecin($cnx, $medecin_id) {
        // Only fetch availability for today and the future
        $req = $cnx->prepare("SELECT * FROM disponibilites WHERE medecin_id = :mid AND date >= CURDATE() ORDER BY date ASC, heure_debut ASC");
        $req->execute([':mid' => $medecin_id]);
        return $req->fetchAll(PDO::FETCH_ASSOC);
    }

  
    public static function existe($cnx, $medecin_id, $date, $debut, $fin) {
        $req = $cnx->prepare("SELECT COUNT(*) FROM disponibilites WHERE medecin_id = :mid AND date = :date AND heure_debut = :deb AND heure_fin = :fin");
        $req->execute([':mid' => $medecin_id, ':date' => $date, ':deb' => $debut, ':fin' => $fin]);
        return $req->fetchColumn() > 0;
    }
}
?>