<?php

require_once 'Utilisateur.php';

class Admin extends Utilisateur {
    
    public function __construct($nom, $email, $mot_de_passe) {
        parent::__construct($nom, $email, $mot_de_passe, 'ADMIN');
    }

    
    public static function getStats($cnx) {
        $stats = [];
        
        $reqTotal = $cnx->query("SELECT COUNT(*) FROM utilisateurs");
        $stats['total'] = $reqTotal->fetchColumn();
        
        $reqMed = $cnx->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'MEDECIN'");
        $stats['medecins'] = $reqMed->fetchColumn();
        
        $reqPat = $cnx->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'PATIENT'");
        $stats['patients'] = $reqPat->fetchColumn();
        
        $reqRdv = $cnx->query("SELECT COUNT(*) FROM rendez_vous");
        $stats['rdv'] = $reqRdv->fetchColumn();
        
        return $stats;
    }
}
?>