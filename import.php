<?php
/*
 * Import d'une liste de participants (Word, Excel ou CSV) :
 *   1. envoi du fichier → lecture et repérage des colonnes ;
 *   2. aperçu : un lot par formation, participants à cocher, partenaire, dates, modèle ;
 *   3. création des lots (en attente de validation).
 */
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/lecture_liste.php';
exiger_connexion();

const TAILLE_MAX = 5 * 1024 * 1024;

$pdo = db();
$catalogue = $pdo->query('SELECT * FROM formations WHERE actif = 1 ORDER BY nom')->fetchAll();
$modeles = $pdo->query('SELECT id, nom FROM modeles ORDER BY id')->fetchAll();
$erreur = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    $action = $_POST['action'] ?? '';

    if ($action === 'analyser') {
        $f = $_FILES['fichier'] ?? null;
        $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $erreur = 'Choisissez un fichier.';
        } elseif ($f['size'] > TAILLE_MAX) {
            $erreur = 'Fichier trop volumineux (5 Mo au maximum).';
        } elseif (!in_array($ext, ['xlsx', 'docx', 'csv'], true)) {
            $erreur = 'Format non pris en charge : utilisez un fichier Word (.docx), Excel (.xlsx) ou CSV. '
                    . 'Pour un ancien .doc ou .xls, ouvrez-le et « Enregistrer sous » au format récent.';
        } else {
            try {
                $r = detecter_participants(lire_lignes($f['tmp_name'], $ext));
                if (!$r['groupes']) {
                    $erreur = $r['entetes']
                        ? 'Le tableau a été trouvé, mais il ne contient aucun nom de participant.'
                        : 'Aucun tableau de participants trouvé : il faut une colonne dont le titre contient « Nom ».';
                } else {
                    $_SESSION['import'] = ['fichier' => basename((string) $f['name']), 'groupes' => $r['groupes'], 'ignores' => $r['ignores']];
                    rediriger('import.php?etape=apercu');
                }
            } catch (Throwable $ex) {
                error_log('[attestations] import : ' . $ex->getMessage());
                $erreur = $ex instanceof RuntimeException || $ex instanceof InvalidArgumentException
                    ? $ex->getMessage() : 'Le fichier n\'a pas pu être lu.';
            }
        }
    } elseif ($action === 'importer' && isset($_SESSION['import'])) {
        $import = $_SESSION['import'];
        $date = fn(string $c): ?string => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST[$c] ?? '')) ? $_POST[$c] : null;
        $modeleId = (int) ($_POST['modele_id'] ?? 0);
        $partenaire = trim((string) ($_POST['partenaire'] ?? ''));
        $parId = array_column($catalogue, null, 'id');

        if (!in_array($modeleId, array_map('intval', array_column($modeles, 'id')), true)) {
            $erreur = 'Choisissez un modèle.';
        } elseif ($date('date_debut') && $date('date_fin') && $date('date_fin') < $date('date_debut')) {
            $erreur = 'La date de fin doit être postérieure à la date de début.';
        } else {
            $crees = [];
            $total = 0;
            $pdo->beginTransaction();
            foreach (array_values($import['groupes']) as $g => $participants) {
                $choisis = array_map('intval', (array) ($_POST['inclure'][$g] ?? []));
                $liste = array_values(array_filter($participants, fn($i) => in_array($i, $choisis, true), ARRAY_FILTER_USE_KEY));
                if (!$liste) {
                    continue;
                }
                $fid = (int) ($_POST['formation'][$g] ?? 0);
                $f = $parId[$fid] ?? null;
                $intitule = $f['nom'] ?? trim((string) ($_POST['intitule'][$g] ?? '')) ?: 'Formation';
                $lotId = creer_lot([
                    'modele_id' => $modeleId, 'formation_id' => $f['id'] ?? null, 'formation' => $intitule,
                    'competences' => $f['competences'] ?? null, 'duree' => $f['duree'] ?? null,
                    'date_debut' => $date('date_debut'), 'date_fin' => $date('date_fin'),
                    'date_delivrance' => $date('date_delivrance') ?? date('Y-m-d'),
                    'lieu' => $CONFIG['lieu_defaut'] ?? null, 'lieu_delivrance' => $CONFIG['lieu_defaut'] ?? null,
                    'partenaire' => $partenaire,
                ], $liste);
                $crees[] = "$intitule (" . count($liste) . ')';
                $total += count($liste);
            }
            if (!$crees) {
                $pdo->rollBack();
                $erreur = 'Aucun participant coché : rien à importer.';
            } else {
                $pdo->commit();
                journaliser('import', "{$import['fichier']} — $total attestation(s) : " . implode(', ', $crees) . ($partenaire ? " — $partenaire" : ''));
                unset($_SESSION['import']);
                flash("$total attestation(s) importée(s) en " . count($crees) . ' lot(s). '
                    . ($date('date_debut') ? '' : 'Pensez à compléter les dates. ') . 'Les lots attendent la validation du directeur.');
                rediriger('historique.php?' . http_build_query(array_filter(['partenaire' => $partenaire])));
            }
        }
    } elseif ($action === 'abandonner') {
        unset($_SESSION['import']);
        rediriger('import.php');
    }
}

$import = ($_GET['etape'] ?? '') === 'apercu' ? ($_SESSION['import'] ?? null) : null;

/* Aperçu : formation proposée pour chaque groupe et personnes déjà présentes dans l'application. */
$groupes = [];
if ($import) {
    $deja = $pdo->prepare('SELECT COUNT(*) FROM attestations a JOIN lots l ON l.id = a.lot_id
                           WHERE LOWER(a.nom) = LOWER(?) AND l.formation = ? AND a.annulee_le IS NULL');
    foreach (array_values($import['groupes']) as $g => $participants) {
        $brut = (string) array_keys($import['groupes'])[$g];
        $f = associer_formation($brut, $catalogue);
        $lignes = [];
        foreach ($participants as $i => [$nom, $mention]) {
            $deja->execute([$nom, $f['nom'] ?? $brut]);
            $lignes[] = ['i' => $i, 'nom' => $nom, 'mention' => $mention, 'deja' => (bool) $deja->fetchColumn()];
        }
        $groupes[] = ['brut' => $brut, 'formation' => $f, 'lignes' => $lignes];
    }
}

page('Importer une liste', 'importer', function () use ($import, $groupes, $catalogue, $modeles, $erreur) {
    global $CONFIG; ?>
    <div class="titre-page">
        <div>
            <h1>Importer une liste</h1>
            <p class="muted">Déposez la liste reçue (Word, Excel ou CSV) : l'application repère les noms, les filières et les mentions,
                et crée un lot par formation.</p>
        </div>
    </div>
    <?php if ($erreur): ?><div class="alerte erreur" role="alert"><?= e($erreur) ?></div><?php endif; ?>

    <?php if (!$import): ?>
        <section class="carte formulaire-etroit">
            <h2><span class="etape">1</span> Le fichier</h2>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_champ() ?><input type="hidden" name="action" value="analyser">
                <label class="depot">
                    <input type="file" name="fichier" accept=".xlsx,.docx,.csv" required>
                    <span>Fichier .docx, .xlsx ou .csv — 5 Mo au maximum</span>
                </label>
                <button class="btn">Analyser le fichier</button>
            </form>
            <div class="aide">
                <strong>Ce qui est reconnu</strong>
                <ul>
                    <li>Un ou plusieurs tableaux avec une colonne <em>Nom</em> (ou <em>Noms et prénoms</em>).</li>
                    <li>Colonnes facultatives : <em>Filière</em> / <em>Formation</em>, <em>Mention</em>, <em>Observations</em>.</li>
                    <li>Les personnes marquées « désisté », « abandon » ou « exclu » sont écartées ; les lignes de total et les intertitres sont ignorés.</li>
                </ul>
            </div>
        </section>
    <?php else: ?>
        <form method="post">
            <?= csrf_champ() ?><input type="hidden" name="action" value="importer">
            <section class="carte">
                <h2><span class="etape">2</span> Vérifiez la liste</h2>
                <p class="muted">Fichier : <strong><?= e($import['fichier']) ?></strong> —
                    <?= array_sum(array_map(fn($g) => count($g['lignes']), $groupes)) ?> participant(s) en <?= count($groupes) ?> formation(s).
                    Décochez les personnes à ne pas importer. Celles déjà présentes dans l'application pour la même formation sont décochées.</p>
                <?php if ($import['ignores']): ?>
                    <div class="alerte attention">
                        <strong>Écartés automatiquement :</strong>
                        <?= e(implode(' · ', array_map(fn($x) => "{$x[0]} ({$x[1]})", $import['ignores']))) ?>
                    </div>
                <?php endif; ?>

                <?php foreach ($groupes as $g => $grp): ?>
                    <fieldset class="groupe-import">
                        <legend>
                            <?= e($grp['brut'] ?: 'Formation non précisée') ?> — <?= count($grp['lignes']) ?> personne(s)
                        </legend>
                        <div class="deux-col">
                            <label>Formation du catalogue
                                <select name="formation[<?= $g ?>]">
                                    <option value="0">— Autre (intitulé ci-contre) —</option>
                                    <?php foreach ($catalogue as $f): ?>
                                        <option value="<?= (int) $f['id'] ?>" <?= ($grp['formation']['id'] ?? null) == $f['id'] ? 'selected' : '' ?>><?= e($f['nom']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>Intitulé si « Autre »
                                <input name="intitule[<?= $g ?>]" value="<?= e($grp['brut']) ?>">
                            </label>
                        </div>
                        <div class="liste-cases">
                            <label class="case-tout"><input type="checkbox" data-tout-cocher="inclure[<?= $g ?>][]" checked> Tout</label>
                            <?php foreach ($grp['lignes'] as $l): ?>
                                <label class="<?= $l['deja'] ? 'deja' : '' ?>">
                                    <input type="checkbox" name="inclure[<?= $g ?>][]" value="<?= (int) $l['i'] ?>" <?= $l['deja'] ? '' : 'checked' ?>>
                                    <?= e($l['nom']) ?><?php if ($l['mention']): ?> <span class="muted">· <?= e($l['mention']) ?></span><?php endif; ?>
                                    <?php if ($l['deja']): ?> <span class="statut attente">déjà présent</span><?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                <?php endforeach; ?>
            </section>

            <section class="carte">
                <h2><span class="etape">3</span> Informations communes</h2>
                <div class="deux-col">
                    <label>Partenaire / commanditaire
                        <input name="partenaire" list="partenaires" placeholder="Ex. ONAPE, Armée de l'Air">
                    </label>
                    <label>Date de délivrance
                        <input type="date" name="date_delivrance" value="<?= e(date('Y-m-d')) ?>">
                    </label>
                </div>
                <datalist id="partenaires"><?php foreach (partenaires_connus() as $p): ?><option value="<?= e($p) ?>"><?php endforeach; ?></datalist>
                <div class="deux-col">
                    <label>Date de début de la formation <input type="date" name="date_debut"></label>
                    <label>Date de fin <input type="date" name="date_fin"></label>
                </div>
                <p class="muted">Les dates peuvent rester vides et être complétées plus tard, lot par lot ou ensemble depuis l'historique.</p>
                <h3>Modèle d'attestation</h3>
                <div class="choix-modeles">
                    <?php foreach ($modeles as $i => $m): ?><?= carte_modele($m, $i === 0) ?><?php endforeach; ?>
                </div>
                <div class="boutons">
                    <button class="btn large">Créer les lots</button>
                </div>
            </section>
        </form>
        <form method="post" class="en-ligne">
            <?= csrf_champ() ?><input type="hidden" name="action" value="abandonner">
            <button class="btn secondaire">Abandonner et choisir un autre fichier</button>
        </form>
    <?php endif; ?>
<?php });
