<?php
/* Déconnexion : uniquement par formulaire POST protégé (un simple lien pourrait être déclenché à l'insu de l'utilisateur). */
require __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    rediriger('index.php');
}
csrf_verifier();

$_SESSION = [];
$p = session_get_cookie_params();
setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'],
                               'httponly' => true, 'samesite' => $p['samesite']]);
session_destroy();
rediriger('login.php');
