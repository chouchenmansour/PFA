<?php
session_start();
require_once '../config/database.php';

$cnx = $db; 


if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'ADMIN') {
    header('Location: ../view/login.php');
    exit();
}

if (isset($_GET['idu'])) {
    $target_id = (int)$_GET['idu'];

    
    if ($target_id === (int)$_SESSION['id']) {
        header('Location: ../view/admin_dashboard.php?msg=self');
        exit();
    }

    
    $req = $cnx->prepare("DELETE FROM utilisateurs WHERE id = :id");
    $ok  = $req->execute([':id' => $target_id]);

    header('Location: ../view/admin_dashboard.php?msg=' . ($ok ? 'deleted' : 'error'));
    exit();
}

header('Location: ../view/admin_dashboard.php');
exit();
?>