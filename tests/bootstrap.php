<?php
declare(strict_types=1);

error_reporting(E_ALL);

$root = dirname(__DIR__);
set_include_path(get_include_path() . PATH_SEPARATOR . $root . DIRECTORY_SEPARATOR . 'model');

require_once $root . '/vendor/autoload.php';
require_once $root . '/model/Utilisateur.php';
require_once $root . '/model/Patient.php';
require_once $root . '/model/Medecin.php';
require_once $root . '/model/Disponibilite.php';
require_once $root . '/model/RendezVous.php';
require_once $root . '/model/Notification.php';
require_once $root . '/model/Admin.php';
require_once $root . '/controller/traitement.php';
