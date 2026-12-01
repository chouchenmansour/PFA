<?php
session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'ADMIN') {
    header('Location: ../view/login.php');
    exit();
}

require_once '../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = $_POST['user_id'] ?? null;
    $nom = trim($_POST['nom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$id || empty($nom) || empty($email)) {
        header('Location: ../view/admin_dashboard.php?msg=error');
        exit();
    }

    $check = $db->prepare("SELECT id FROM utilisateurs WHERE email = :email AND id != :id");
    $check->execute([':email' => $email, ':id' => $id]);
    if ($check->fetch()) {
        header('Location: ../view/admin_dashboard.php?msg=email_exists');
        exit();
    }

    if (!empty($password)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $db->prepare("UPDATE utilisateurs SET nom = :nom, email = :email, mot_de_passe = :pwd WHERE id = :id");
        $ok = $stmt->execute([
            ':nom' => $nom,
            ':email' => $email,
            ':pwd' => $hashed,
            ':id' => $id
        ]);
    } else {
        $stmt = $db->prepare("UPDATE utilisateurs SET nom = :nom, email = :email WHERE id = :id");
        $ok = $stmt->execute([
            ':nom' => $nom,
            ':email' => $email,
            ':id' => $id
        ]);
    }

    if ($ok) {
        header('Location: ../view/admin_dashboard.php?msg=updated');
    } else {
        header('Location: ../view/admin_dashboard.php?msg=error');
    }
    exit();
} else {
    header('Location: ../view/admin_dashboard.php');
    exit();
}