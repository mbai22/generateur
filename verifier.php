<?php
/*
 * Vérification publique d'une attestation (adresse encodée dans son code QR).
 * Accessible sans connexion. Le jeton est aléatoire (64 bits) : impossible de deviner
 * l'adresse d'une autre attestation.
 */
require __DIR__ . '/includes/bootstrap.php';

$jeton = (string) ($_GET['c'] ?? '');
$attestation = null;

if (preg_match('/^[a-f0-9]{16}$/', $jeton) && db_installee()) {
    migrer_jetons();
    migrations_uniques();
    $st = db()->prepare('SELECT a.nom, a.numero, a.mention, a.annulee_le, l.valide_le, l.formation, l.date_debut, l.date_fin, l.duree, l.lieu,
                                l.date_delivrance, l.lieu_delivrance
                         FROM attestations a JOIN lots l ON l.id = a.lot_id WHERE a.jeton = ?');
    $st->execute([$jeton]);
    $attestation = $st->fetch() ?: null;
}

if (!$attestation && $jeton !== 'apercu') {
    http_response_code(404);
}

page_simple('Vérification d\'attestation', function () use ($attestation, $jeton) {
    global $CONFIG; ?>
    <?php if ($attestation && $attestation['annulee_le']): ?>
        <div class="verif verif-ko" role="alert">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17"/></svg>
            <div><strong>Attestation annulée</strong><span>L'attestation N° <?= e($attestation['numero']) ?> a été annulée par <?= e($CONFIG['organisme']) ?>
                le <?= e(date_fr(substr($attestation['annulee_le'], 0, 10))) ?>. Elle n'est plus valable.</span></div>
        </div>
        <p class="verif-note">Si un nouveau document vous a été remis, scannez son propre code QR. En cas de doute, contactez l'école.</p>
    <?php elseif ($attestation && !$attestation['valide_le']): ?>
        <div class="verif verif-info" role="status">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8h.01M11 12h1v5h1"/><circle cx="12" cy="12" r="9"/></svg>
            <div><strong>En attente de validation</strong><span>Ce document est un projet : il n'a pas encore été validé par la direction de <?= e($CONFIG['organisme']) ?>.</span></div>
        </div>
    <?php elseif ($attestation): ?>
        <div class="verif verif-ok" role="status">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
            <div><strong>Attestation authentique</strong><span>délivrée par <?= e($CONFIG['organisme']) ?></span></div>
        </div>
        <dl class="verif-details">
            <dt>Titulaire</dt><dd class="verif-nom"><?= e($attestation['nom']) ?></dd>
            <dt>Formation</dt><dd><?= e($attestation['formation']) ?></dd>
            <?php if ($attestation['date_debut'] || $attestation['date_fin']): ?>
                <dt>Période</dt><dd><?= e(ucfirst(periode_fr($attestation['date_debut'], $attestation['date_fin']))) ?></dd>
            <?php endif; ?>
            <?php if ($attestation['duree']): ?><dt>Durée</dt><dd><?= e($attestation['duree']) ?></dd><?php endif; ?>
            <?php if ($attestation['mention']): ?><dt>Mention</dt><dd><?= e($attestation['mention']) ?></dd><?php endif; ?>
            <dt>Délivrée</dt><dd>à <?= e($attestation['lieu_delivrance'] ?: $CONFIG['lieu_defaut']) ?>, le <?= e(date_fr($attestation['date_delivrance'])) ?></dd>
            <dt>N° d'enregistrement</dt><dd><?= e($attestation['numero']) ?></dd>
        </dl>
        <p class="verif-note">Vérifiez que ces informations correspondent exactement à celles imprimées sur l'attestation présentée.</p>
    <?php elseif ($jeton === 'apercu'): ?>
        <div class="verif verif-info" role="status">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8h.01M11 12h1v5h1"/><circle cx="12" cy="12" r="9"/></svg>
            <div><strong>Aperçu de modèle</strong><span>Ce code QR provient d'un aperçu : il ne correspond à aucune attestation réelle.</span></div>
        </div>
    <?php else: ?>
        <div class="verif verif-ko" role="alert">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 7l10 10M17 7L7 17"/></svg>
            <div><strong>Attestation introuvable</strong><span>Aucune attestation de <?= e($CONFIG['organisme']) ?> ne correspond à ce code.</span></div>
        </div>
        <p class="verif-note">Ce document n'a pas été délivré par notre établissement, ou le code a été mal lu. En cas de doute, contactez l'école.</p>
    <?php endif; ?>
<?php });
