<?php
/* Page « introuvable » (ErrorDocument 404 dans .htaccess). */
http_response_code(404);
header('X-Robots-Tag: noindex, nofollow');
$code_erreur = 404;
require __DIR__ . '/includes/erreur.php';
