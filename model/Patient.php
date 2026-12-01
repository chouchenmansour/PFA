<?php
class Patient
{
    private $id;
    private $nom;
    private $email;
    private $telephone;
    private $mot_de_passe;
    private $role = 'PATIENT';

    public function __construct(array $data = [])
    {
        if (!empty($data)) {
            $this->id           = $data['id'] ?? null;
            $this->nom          = $data['nom'] ?? '';
            $this->email        = $data['email'] ?? '';
            $this->telephone    = $data['telephone'] ?? null;
            $this->mot_de_passe = $data['mot_de_passe'] ?? '';
            $this->role         = $data['role'] ?? 'PATIENT';
        }
    }

   
    public function getId() { return $this->id; }
    public function getNomComplet() { return $this->nom; }
    public function getEmail() { return $this->email; }
    public function getTelephone() { return $this->telephone; }
    
    
    public function getPrenom() { 
        $parts = explode(' ', $this->nom, 2);
        return $parts[0] ?? '';
    }
    public function getNomFamille() {
        $parts = explode(' ', $this->nom, 2);
        return $parts[1] ?? '';
    }

   
    public static function register($cnx, $nom, $email, $telephone, $password)
    {
        $hashed = password_hash($password, PASSWORD_BCRYPT);
        $stmt = $cnx->prepare("
            INSERT INTO utilisateurs (nom, email, telephone, mot_de_passe, role) 
            VALUES (:nom, :email, :tel, :mdp, 'PATIENT')
        ");
        $stmt->execute([
            ':nom'   => $nom,
            ':email' => $email,
            ':tel'   => $telephone,
            ':mdp'   => $hashed
        ]);
        return $cnx->lastInsertId();
    }

    
    public static function getById($cnx, $id)
    {
        $stmt = $cnx->prepare("SELECT * FROM utilisateurs WHERE id = :id AND role = 'PATIENT' LIMIT 1");
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? new self($row) : null;
    }

   
    public static function getByEmail($cnx, $email)
    {
        $stmt = $cnx->prepare("SELECT * FROM utilisateurs WHERE email = :email AND role = 'PATIENT' LIMIT 1");
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? new self($row) : null;
    }

    
    public function updateProfile($cnx, $nom, $telephone)
    {
        $stmt = $cnx->prepare("
            UPDATE utilisateurs 
            SET nom = :nom, telephone = :tel 
            WHERE id = :id AND role = 'PATIENT'
        ");
        $this->nom = $nom;
        $this->telephone = $telephone;
        
        return $stmt->execute([
            ':nom' => $nom,
            ':tel' => $telephone,
            ':id'  => $this->id
        ]);
    }

    
    public function changePassword($cnx, $currentPlain, $newPlain)
    {
        if (!password_verify($currentPlain, $this->mot_de_passe)) {
            throw new Exception("Mot de passe actuel incorrect.");
        }
        
        $hashed = password_hash($newPlain, PASSWORD_BCRYPT);
        $stmt = $cnx->prepare("UPDATE utilisateurs SET mot_de_passe = :mdp WHERE id = :id");
        $success = $stmt->execute([
            ':mdp' => $hashed,
            ':id'  => $this->id
        ]);
        
        if ($success) {
            $this->mot_de_passe = $hashed;
        }
        return $success;
    }
}
?>