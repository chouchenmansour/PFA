<?php
// view/login.php
session_start();

// Empêcher le cache navigateur après logout/login
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

require_once '../config/database.php';
require_once '../controller/traitement.php';

$cnx = $db;

/**
 * Escape HTML output.
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * Check if a column exists in a table.
 */
function column_exists(PDO $db, string $table, string $column): bool
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }

    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $stmt->execute([$column]);
        return $stmt->rowCount() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Normalize role values.
 */
function sahtek_normalize_role($role): string
{
    $role = strtoupper(trim((string) $role));
    $role = str_replace(['-', ' '], '_', $role);

    if ($role === 'SUPERADMIN') {
        return 'SUPER_ADMIN';
    }

    return $role;
}

/**
 * Dashboard router.
 */
function sahtek_dashboard_for_role($role): ?string
{
    $role = sahtek_normalize_role($role);

    return match ($role) {
        'SUPER_ADMIN' => 'super_admin_dashboard.php',
        'ADMIN'       => 'admin_dashboard.php',
        'MEDECIN'     => 'doctor_dashboard.php',
        'SECRETAIRE'  => 'secretaire_dashboard.php',
        'PATIENT'     => 'patient_dashboard.php',
        default       => null,
    };
}

/**
 * Clear invalid session to prevent redirect loops.
 */
function sahtek_clear_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}

/**
 * Read value from array/object user returned by ConnectUser().
 */
function sahtek_user_value($user, string $key, $default = null)
{
    if (is_array($user) && array_key_exists($key, $user)) {
        return $user[$key];
    }

    if (is_object($user) && isset($user->{$key})) {
        return $user->{$key};
    }

    return $default;
}

/**
 * Reload full user data from DB after ConnectUser().
 * This ensures we have hopital_id, secteur_id, actif, verification_status if they exist.
 */
function sahtek_fetch_full_user(PDO $cnx, $loginUser, array $post): ?array
{
    $userId = (int) sahtek_user_value($loginUser, 'id', 0);
    $email = strtolower(trim((string) ($post['email'] ?? sahtek_user_value($loginUser, 'email', ''))));

    $columns = [
        'id',
        'nom',
        'email',
        'role'
    ];

    $optionalColumns = [
        'specialite',
        'hopital_id',
        'secteur_id',
        'actif',
        'deleted_at',
        'deleted_by',
        'verification_status',
        'doctor_document_path',
        'medical_file'
    ];

    foreach ($optionalColumns as $column) {
        if (column_exists($cnx, 'utilisateurs', $column)) {
            $columns[] = $column;
        }
    }

    $selectSql = '`' . implode('`, `', $columns) . '`';

    try {
        if ($userId > 0) {
            $stmt = $cnx->prepare("
                SELECT $selectSql
                FROM utilisateurs
                WHERE id = :id
                LIMIT 1
            ");

            $stmt->execute([':id' => $userId]);
            $fullUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($fullUser) {
                return $fullUser;
            }
        }

        if ($email !== '') {
            $stmt = $cnx->prepare("
                SELECT $selectSql
                FROM utilisateurs
                WHERE email = :email
                LIMIT 1
            ");

            $stmt->execute([':email' => $email]);
            $fullUser = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($fullUser) {
                return $fullUser;
            }
        }
    } catch (PDOException $e) {
        return null;
    }

    return null;
}

/**
 * Role-specific account checks.
 */
function sahtek_validate_user_for_login(PDO $cnx, array $user): ?string
{
    $role = sahtek_normalize_role($user['role'] ?? '');

    if (array_key_exists('actif', $user) && (int) $user['actif'] !== 1) {
        return "Ce compte est désactivé. Contactez l'administration.";
    }

    if (array_key_exists('deleted_at', $user) && !empty($user['deleted_at'])) {
        return "Ce compte a été désactivé. Contactez l'administration.";
    }

    if ($role === 'ADMIN') {
        if (array_key_exists('hopital_id', $user) && empty($user['hopital_id'])) {
            return "Ce compte administrateur n'est rattaché à aucun hôpital.";
        }
    }

    if ($role === 'SECRETAIRE') {
        if (array_key_exists('hopital_id', $user) && empty($user['hopital_id'])) {
            return "Ce compte secrétaire n'est rattaché à aucun hôpital.";
        }

        if (column_exists($cnx, 'utilisateurs', 'secteur_id') && empty($user['secteur_id'])) {
            return "Ce compte secrétaire n'est rattaché à aucun secteur. Contactez l'admin local.";
        }
    }

    if ($role === 'MEDECIN') {
        if (array_key_exists('hopital_id', $user) && empty($user['hopital_id'])) {
            return "Ce compte médecin n'est rattaché à aucun hôpital.";
        }

        if (array_key_exists('verification_status', $user)) {
            $status = strtoupper(trim((string) $user['verification_status']));

            if ($status === 'PENDING') {
                return "Votre compte médecin est en attente de validation par l'admin local.";
            }

            if ($status === 'REJECTED') {
                return "Votre compte médecin a été refusé. Contactez l'administration.";
            }
        }
    }

    if ($role === 'SUPER_ADMIN') {
        // Super Admin is global. hopital_id should normally be NULL.
        return null;
    }

    return null;
}

/**
 * Existing valid session → route directly.
 * Invalid session → clear it to prevent redirect loops.
 */
if (!empty($_SESSION['id']) && !empty($_SESSION['role'])) {
    $target = sahtek_dashboard_for_role($_SESSION['role']);

    if ($target !== null) {
        header('Location: ' . $target);
        exit();
    }

    sahtek_clear_session();
    session_start();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $loginUser = ConnectUser($cnx, $_POST);

    if ($loginUser) {
        $fullUser = sahtek_fetch_full_user($cnx, $loginUser, $_POST);

        if (!$fullUser) {
            $error = "Compte introuvable après authentification.";
        } else {
            $role = sahtek_normalize_role($fullUser['role'] ?? '');
            $target = sahtek_dashboard_for_role($role);

            if ($target === null) {
                $error = "Rôle utilisateur non reconnu.";
            } else {
                $validationError = sahtek_validate_user_for_login($cnx, $fullUser);

                if ($validationError !== null) {
                    $error = $validationError;
                } else {
                    session_regenerate_id(true);

                    $_SESSION['id']                  = (int) $fullUser['id'];
                    $_SESSION['nom']                 = $fullUser['nom'] ?? '';
                    $_SESSION['email']               = $fullUser['email'] ?? '';
                    $_SESSION['role']                = $role;
                    $_SESSION['specialite']          = $fullUser['specialite'] ?? '';
                    $_SESSION['hopital_id']          = $fullUser['hopital_id'] ?? null;
                    $_SESSION['secteur_id']          = $fullUser['secteur_id'] ?? null;
                    $_SESSION['verification_status'] = $fullUser['verification_status'] ?? null;

                    header('Location: ' . $target);
                    exit();
                }
            }
        }
    } else {
        $error = "Email ou mot de passe incorrect.";
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Connexion | Sahtek</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="sante-tunisie.css">

    <style>
        body {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            background: linear-gradient(135deg, #e8f8f5 0%, #f0f7ff 50%, #fef9ee 100%);
            overflow-x: hidden;
            padding: 32px 16px;
        }

        .bg-blobs {
            position: absolute;
            inset: 0;
            z-index: 0;
            pointer-events: none;
        }

        @keyframes floatBlob {
            0%   { transform: translate(0px, 0px) scale(1); }
            33%  { transform: translate(30px, -40px) scale(1.05); }
            66%  { transform: translate(-20px, 20px) scale(0.95); }
            100% { transform: translate(0px, 0px) scale(1); }
        }

        .blob {
            position: absolute;
            border-radius: 50%;
            filter: blur(80px);
            opacity: .20;
            animation: floatBlob 12s ease-in-out infinite alternate;
        }

        .blob-1 {
            width: 400px;
            height: 400px;
            background: #2dd4bf;
            top: -100px;
            left: -100px;
        }

        .blob-2 {
            width: 350px;
            height: 350px;
            background: #f59e0b;
            bottom: -80px;
            right: -80px;
            animation-duration: 16s;
        }

        .blob-3 {
            width: 300px;
            height: 300px;
            background: #0b3b5f;
            top: 50%;
            left: 40%;
            opacity: .08;
        }

        .login-card {
            width: 100%;
            max-width: 500px;
            padding: 2.4rem;
            background: rgba(255, 255, 255, 0.72);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
            border: 1px solid rgba(255, 255, 255, 0.82);
            border-radius: 28px;
            box-shadow: 0 18px 54px rgba(11, 59, 95, 0.10);
            z-index: 5;
        }

        .form-control:focus {
            border-color: #2dd4bf !important;
            box-shadow: 0 0 0 3px rgba(45, 212, 191, 0.25) !important;
        }

        .btn-primary {
            background: linear-gradient(135deg, #0b3b5f, #2dd4bf);
            border: none;
            color: white;
            transition: transform 0.2s, filter 0.2s;
        }

        .btn-primary:hover {
            filter: brightness(0.98);
            transform: translateY(-1px);
        }
    </style>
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

    <div class="glass-card login-card text-center animate-slide-up" style="animation-delay: 0.1s;">
        <div class="mx-auto mb-4 shadow-sm"
             style="width:80px;height:80px;border-radius:22px;background:white;color:#2dd4bf;display:flex;align-items:center;justify-content:center;font-size:2.5rem;border:2px solid rgba(45,212,191,0.2);">
            <i class="bi bi-heart-pulse-fill"></i>
        </div>

        <h3 class="fw-bold brand-text mb-2" style="color: #0b3b5f;">Bon retour !</h3>
        <p class="text-muted mb-4">Connectez-vous pour accéder à votre espace Sahtek.</p>

        <?php if ($error): ?>
            <div class="alert alert-danger text-start rounded-3 py-2 mb-3" style="font-size: 0.88rem;">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['registered'])): ?>
            <div class="alert alert-success text-start rounded-3 py-2 mb-3" style="font-size: 0.88rem;">
                <i class="bi bi-check-circle-fill me-2"></i>Compte créé avec succès ! Connectez-vous.
            </div>
        <?php endif; ?>

        <?php if (isset($_GET['logout'])): ?>
            <div class="alert alert-info text-start rounded-3 py-2 mb-3" style="font-size: 0.88rem;">
                <i class="bi bi-info-circle-fill me-2"></i>Vous avez été déconnecté.
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="on">
            <div class="form-floating mb-3 text-start">
                <input
                    type="email"
                    class="form-control bg-light border-0 py-3"
                    id="emailInput"
                    name="email"
                    placeholder="email@exemple.com"
                    style="border-radius:14px;"
                    required
                    value="<?= e($_POST['email'] ?? '') ?>"
                >
                <label for="emailInput" class="text-muted px-4">Adresse email</label>
            </div>

            <div class="form-floating mb-4 text-start">
                <input
                    type="password"
                    class="form-control bg-light border-0 py-3"
                    id="passwordInput"
                    name="password"
                    placeholder="Mot de passe"
                    style="border-radius:14px;"
                    required
                >
                <label for="passwordInput" class="text-muted px-4">Mot de passe</label>
            </div>

            <button class="btn btn-primary w-100 py-3 mb-4 rounded-pill shadow-sm"
                    type="submit"
                    style="font-size:1.05rem; font-weight: 600;">
                <i class="bi bi-shield-lock me-2"></i>Se connecter
            </button>

            <p class="text-muted small mb-0">Pas encore de compte ?
                <a href="register.php" class="fw-bold text-decoration-none" style="color: #2dd4bf;">
                    Créer un compte
                </a>
            </p>
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="sahtek-transition.js"></script>
</body>
</html>
