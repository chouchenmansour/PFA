<?php


class Utilisateur {
    public $id;
    public $nom;
    public $email;
    public $mot_de_passe;
    public $role;
    public $telephone;
    public $specialite;
    public $poste;
    public $hopital_id;

    public function __construct($nom, $email, $mot_de_passe, $role) {
        $this->nom          = $nom;
        $this->email        = $email;
        $this->mot_de_passe = $mot_de_passe;
        $this->role         = $role;
    }
}
?>