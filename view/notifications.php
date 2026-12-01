<?php
session_start();

// PREVENT BROWSER CACHING
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';

if (!isset($_SESSION['id'])) {
    header('Location: login.php');
    exit();
}

$user_id = $_SESSION['id'];
$user_nom = $_SESSION['nom'] ?? 'Utilisateur';

// Mark as read logic
if (isset($_GET['mark_read'])) {
    try {
        $stmt = $db->prepare("UPDATE notifications SET lu = 1 WHERE utilisateur_id = :uid");
        $stmt->execute([':uid' => $user_id]);
        header("Location: notifications.php");
        exit();
    } catch (PDOException $e) {
        // Silently handle if table/column isn't ready
    }
}

// Fetch Notifications safely
$notifications = [];
try {
    // Check if table exists
    $tableExists = $db->query("SHOW TABLES LIKE 'notifications'")->rowCount() > 0;
    if ($tableExists) {
        // Ordering by ID descending (or date if you have it)
        $stmt = $db->prepare("SELECT * FROM notifications WHERE utilisateur_id = :uid ORDER BY id DESC LIMIT 50");
        $stmt->execute([':uid' => $user_id]);
        $notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $e) {
    // Fallback if table structure is missing
}

// Smart Routing
$my_space_link = 'patient_dashboard.php';
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'ADMIN') $my_space_link = 'admin_dashboard.php';
    elseif ($_SESSION['role'] === 'MEDECIN') $my_space_link = 'doctor_dashboard.php';
    elseif ($_SESSION['role'] === 'SECRETAIRE') $my_space_link = 'secretaire_dashboard.php';
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications | Sahtek</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">
</head>
<body>
    <div class="sahtek-transition">
        <div class="glass-slash light-green"></div>
        <div class="glass-slash dark-green"></div>
    </div>
    
    <div class="bg-blobs">
        <div class="blob blob-1"></div>
        <div class="blob blob-2"></div>
        <div class="blob blob-3"></div>
    </div>

    <nav class="navbar navbar-expand-lg glass-panel fixed-top px-3">
        <div class="container">
            <a class="navbar-brand fw-bold brand-text d-flex align-items-center gap-2" href="dashboard.php">
                <i class="bi bi-heart-pulse-fill text-primary"></i> Sahtek
            </a>
            
            <div class="d-flex align-items-center gap-3">
                <span class="fw-bold brand-text me-2 d-none d-md-block">
                    <i class="bi bi-person-circle text-primary me-1"></i> 
                    <?= htmlspecialchars($user_nom) ?>
                </span>
                <a class="btn btn-primary btn-sm rounded-pill px-4 shadow-sm" href="<?= $my_space_link ?>">
                    <i class="bi bi-grid-1x2 me-1"></i> Mon Espace
                </a>
                <a class="btn btn-outline-danger btn-sm rounded-pill px-4" href="logout.php">Déconnexion</a>
            </div>
        </div>
    </nav>
    
    <div style="margin-top: 120px;"></div>

    <div class="container pb-5">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                
                <div class="d-flex justify-content-between align-items-center mb-4 animate-slide-up">
                    <h2 class="fw-bold brand-text mb-0">Vos Notifications</h2>
                    <?php if (!empty($notifications)): ?>
                        <a href="?mark_read=true" class="btn btn-outline-primary btn-sm rounded-pill px-3 shadow-sm">
                            <i class="bi bi-check2-all me-1"></i> Tout marquer comme lu
                        </a>
                    <?php endif; ?>
                </div>

                <div class="glass-card p-4 animate-slide-up" style="animation-delay: 0.1s;">
                    <?php if (empty($notifications)): ?>
                        <div class="text-center py-5">
                            <div class="icon-circle mb-3 mx-auto" style="width: 80px; height: 80px; border-radius: 20px; background: rgba(11, 59, 95, 0.05); color: var(--deep-medical); display: flex; align-items: center; justify-content: center; font-size: 2rem;">
                                <i class="bi bi-bell-slash"></i>
                            </div>
                            <h5 class="fw-bold brand-text">Aucune notification</h5>
                            <p class="text-muted">Vous êtes à jour !</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($notifications as $notif): ?>
                                <?php 
                                    // Parse styling based on Notification Type/Content
                                    $is_unread = isset($notif['lu']) && $notif['lu'] == 0;
                                    $bg_style = $is_unread ? 'background: rgba(45, 212, 191, 0.08); border-left: 4px solid var(--fresh-mint);' : 'background: transparent; border-left: 4px solid transparent;';
                                    
                                    $msg_lower = strtolower($notif['message']);
                                    $icon = "bi-bell text-primary";
                                    $icon_bg = "rgba(11, 59, 95, 0.1)";
                                    
                                    if (strpos($msg_lower, 'accept') !== false || strpos($msg_lower, 'valid') !== false) {
                                        $icon = "bi-check-circle-fill text-success";
                                        $icon_bg = "rgba(40, 167, 69, 0.15)";
                                    } elseif (strpos($msg_lower, 'refus') !== false || strpos($msg_lower, 'annul') !== false) {
                                        $icon = "bi-x-circle-fill text-danger";
                                        $icon_bg = "rgba(220, 53, 69, 0.15)";
                                    } elseif (strpos($msg_lower, 'urgence') !== false) {
                                        $icon = "bi-exclamation-triangle-fill text-warning";
                                        $icon_bg = "rgba(255, 179, 71, 0.15)";
                                    }
                                ?>
                                <div class="list-group-item px-3 py-3 mb-2 rounded-3 border-0 transition-hover" style="<?= $bg_style ?>">
                                    <div class="d-flex gap-3 align-items-center">
                                        <div class="d-flex align-items-center justify-content-center rounded-circle flex-shrink-0" style="width: 45px; height: 45px; background: <?= $icon_bg ?>;">
                                            <i class="bi <?= $icon ?> fs-5"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <p class="mb-1 text-dark <?= $is_unread ? 'fw-bold' : 'fw-normal' ?>">
                                                <?= htmlspecialchars($notif['message']) ?>
                                            </p>
                                        </div>
                                        <?php if ($is_unread): ?>
                                            <span class="badge bg-primary rounded-pill flex-shrink-0">Nouveau</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
</body>
</html>