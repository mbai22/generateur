<?php
/*
 * Page d'erreur générique (500 et 404). Autonome : ne dépend ni de la base ni de la session,
 * pour pouvoir s'afficher même quand c'est elles qui sont en panne.
 * Variable facultative : $code_erreur (404 ou 500, 500 par défaut).
 */
$code_erreur = (int) ($code_erreur ?? 500);
$messages = [
    404 => ['Page introuvable', "La page demandée n'existe pas ou a été déplacée."],
    500 => ['Une erreur est survenue', "Le problème a été enregistré. Réessayez dans un instant ; s'il persiste, prévenez l'administrateur."],
];
[$titre_erreur, $texte_erreur] = $messages[$code_erreur] ?? $messages[500];
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= htmlspecialchars($titre_erreur, ENT_QUOTES, 'UTF-8') ?> · M2E Attestations</title>
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="centre">
    <main class="carte etroite">
        <img class="logo-connexion" src="assets/logo-m2e.png" alt="M2E École Polytechnique" width="190" height="103">
        <h1><?= htmlspecialchars($titre_erreur, ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="muted"><?= htmlspecialchars($texte_erreur, ENT_QUOTES, 'UTF-8') ?></p>
        <a class="btn" href="index.php">Retour au tableau de bord</a>
    </main>
</body>
</html>
