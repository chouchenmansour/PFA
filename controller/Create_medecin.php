<?php
session_start();
require_once '../config/database.php';
require_once '../controller/traitement.php';

$cnx = $db; 


if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'ADMIN') {
    header('Location: ../view/login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $result = AddMedecin($cnx, $_POST);
    
    if ($result === true) {
        $msg = 'created';
    } elseif ($result === 'email_exists') {
        $msg = 'email_exists';
    } else {
        $msg = 'error';
    }

    header('Location: ../view/admin_dashboard.php?msg=' . $msg);
    exit();
}

header('Location: ../view/admin_dashboard.php');
exit();
?>