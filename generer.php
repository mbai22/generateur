<?php
require __DIR__ . '/includes/bootstrap.php';
exiger_connexion();

$modeles = db()->query('SELECT id, nom FROM modeles ORDER BY id')->fetchAll();
$formations = db()->query('SELECT * FROM formations WHERE actif = 1 ORDER BY nom')->fetchAll();

$v = [
    'modele_id'       => $modeles[0]['id'] ?? '',
    'formation_id'    => '',
    'formation'       => '',
    'competences'     => '',
    'date_debut'      => '',
    'date_fin'        => '',
    'duree'           => '',
    'lieu'            => $CONFIG['lieu_defaut'] ?? '',
    'formateur'       => '',
    'date_delivrance' => date('Y-m-d'),
    'lieu_delivrance' => $CONFIG['lieu_defaut'] ?? '',
    'participants'    => '',
];
// Pré-sélection depuis le catalogue : generer.php?formation=3
if (isset($_GET['formation'])) {
    foreach ($formations as $f) {
        if ((int) $f['id'] === (int) $_GET['formation']) {
            $v['formation_id'] = $f['id'];
            $v['formation'] = $f['nom'];
            $v['duree'] = $f['duree'];
            $v['competences'] = $f['competences'];
        }
    }
}
$erreurs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verifier();
    foreach ($v as $cle => $_) {
        $v[$cle] = trim((string) ($_POST[$cle] ?? ''));
    }

    // Une ligne = « Nom » ou « Nom ; Mention ». Lignes vides et doublons ignorés.
    $participants = [];
    $vus = [];
    foreach (preg_split('/\R/u', $v['participants']) as $ligne) {
        [$nom, $mention] = decouper_participant($ligne);
        $cle = mb_strtolower($nom);
        if ($nom !== '' && !isset($vus[$cle])) {
            $vus[$cle] = true;
            $participants[] = [$nom, $mention];
        }
    }

    $idsFormations = array_map('intval', array_column($formations, 'id'));
    $formationId = (int) $v['formation_id'];
    if ($formationId && !in_array($formationId, $idsFormations, true)) {
        $formationId = 0;
    }

    if (!in_array((int) $v['modele_id'], array_map('intval', array_column($modeles, 'id')), true)) {
        $erreurs[] = 'Choisissez un modèle.';
    }
    if ($v['formation'] === '') {
        $erreurs[] = "L'intitulé de la formation est obligatoire.";
    }
    if ($v['date_delivrance'] === '') {
        $erreurs[] = 'La date de délivrance est obligatoire.';
    }
    if ($v['date_debut'] && $v['date_fin'] && $v['date_fin'] < $v['date_debut']) {
        $erreurs[] = 'La date de fin est antérieure à la date de début.';
    }
    if (!$participants) {
        $erreurs[] = 'Saisissez au moins un participant.';
    }

    if (!$erreurs) {
        $pdo = db();
        $maintenant = date('Y-m-d H:i:s');
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO lots (modele_id, formation_id, formation, competences, date_debut, date_fin, duree, lieu,
                       formateur, date_delivrance, lieu_delivrance, cree_par, cree_le) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([
                (int) $v['modele_id'], $formationId ?: null, $v['formation'], $v['competences'],
                $v['date_debut'] ?: null, $v['date_fin'] ?: null, $v['duree'], $v['lieu'], $v['formateur'],
                $v['date_delivrance'], $v['lieu_delivrance'], utilisateur()['identifiant'], $maintenant,
            ]);
        $lotId = (int) $pdo->lastInsertId();

        $ins = $pdo->prepare('INSERT INTO attestations (lot_id, nom, mention, cree_le) VALUES (?,?,?,?)');
        $num = $pdo->prepare('UPDATE attestations SET numero = ? WHERE id = ?');
        foreach ($participants as [$nom, $mention]) {
            $ins->execute([$lotId, $nom, $mention ?: null, $maintenant]);
            $id = (int) $pdo->lastInsertId();
            $num->execute([numero_attestation($id, $v['date_delivrance']), $id]);
        }
        $pdo->commit();

        flash(count($participants) . ' attestation(s) générée(s). Cliquez sur « Imprimer / PDF ».');
        rediriger('lot.php?id=' . $lotId);
    }
}

page('Générer des attestations', 'generer', function () use ($modeles, $formations, $v, $erreurs) { ?>
    <div class="titre-page">
        <div>
            <h1>Générer des attestations</h1>
            <p class="muted">Choisissez la formation, saisissez les participants, puis imprimez ou enregistrez en PDF.</p>
        </div>
    </div>

    <?php if ($erreurs): ?>
        <div class="alerte erreur"><?= implode('<br>', array_map('e', $erreurs)) ?></div>
    <?php endif; ?>

    <form method="post" class="grille-form">
        <?= csrf_champ() ?>
        <section class="carte">
            <h2><span class="etape">1</span> La formation</h2>
            <div class="choix-formations">
                <?php foreach ($formations as $f): ?>
                    <label class="choix">
                        <input type="radio" name="formation_id" value="<?= (int) $f['id'] ?>"
                               data-nom="<?= e($f['nom']) ?>" data-duree="<?= e($f['duree']) ?>" data-competences="<?= e($f['competences']) ?>"
                               <?= (string) $f['id'] === (string) $v['formation_id'] ? 'checked' : '' ?>>
                        <span><?= e($f['nom']) ?><small><?= e($f['duree']) ?></small></span>
                    </label>
                <?php endforeach; ?>
                <label class="choix">
                    <input type="radio" name="formation_id" value="" <?= $v['formation_id'] === '' ? 'checked' : '' ?>>
                    <span>Autre<small>saisie libre</small></span>
                </label>
            </div>

            <label>Intitulé sur l'attestation *
                <input name="formation" value="<?= e($v['formation']) ?>" required placeholder="Ex. Maçonnerie">
            </label>
            <label>Modules / compétences (un par ligne)
                <textarea name="competences" rows="4"><?= e($v['competences']) ?></textarea>
            </label>
            <div class="deux-col">
                <label>Date de début <input type="date" name="date_debut" value="<?= e($v['date_debut']) ?>"></label>
                <label>Date de fin <input type="date" name="date_fin" value="<?= e($v['date_fin']) ?>"></label>
            </div>
            <div class="deux-col">
                <label>Durée <input name="duree" value="<?= e($v['duree']) ?>" placeholder="Ex. 3 mois"></label>
                <label>Lieu de la formation <input name="lieu" value="<?= e($v['lieu']) ?>"></label>
            </div>
            <label>Formateur / intervenant <input name="formateur" value="<?= e($v['formateur']) ?>"></label>
            <div class="deux-col">
                <label>Date de délivrance * <input type="date" name="date_delivrance" value="<?= e($v['date_delivrance']) ?>" required></label>
                <label>Fait à <input name="lieu_delivrance" value="<?= e($v['lieu_delivrance']) ?>"></label>
            </div>
            <label>Modèle d'attestation
                <select name="modele_id" required>
                    <?php foreach ($modeles as $m): ?>
                        <option value="<?= (int) $m['id'] ?>" <?= (string) $m['id'] === (string) $v['modele_id'] ? 'selected' : '' ?>><?= e($m['nom']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </section>

        <section class="carte">
            <h2><span class="etape">2</span> Les participants</h2>
            <label>Un participant par ligne — mention facultative après un point-virgule
                <textarea name="participants" rows="18" required placeholder="Jean DJIMADOUM&#10;Fatimé MAHAMAT ; Très bien&#10;Ali ABAKAR ; Bien"><?= e($v['participants']) ?></textarea>
            </label>
            <p class="muted">Astuce : copiez deux colonnes Excel (Nom | Mention) et collez-les directement. <strong id="compteur">0 participant</strong></p>
            <button class="btn large">Générer les attestations</button>
        </section>
    </form>

    <script>
    (function () {
        const zone = document.querySelector('textarea[name=participants]');
        const compteur = document.getElementById('compteur');
        function maj() {
            const n = zone.value.split(/\r?\n/).filter(l => l.trim() !== '').length;
            compteur.textContent = n + (n > 1 ? ' participants' : ' participant');
        }
        zone.addEventListener('input', maj);
        maj();

        // Choisir une formation du catalogue remplit l'intitulé, la durée et les modules.
        document.querySelectorAll('input[name=formation_id]').forEach(radio => {
            radio.addEventListener('change', () => {
                if (!radio.value) return;
                document.querySelector('input[name=formation]').value = radio.dataset.nom;
                document.querySelector('input[name=duree]').value = radio.dataset.duree;
                document.querySelector('textarea[name=competences]').value = radio.dataset.competences;
            });
        });
    })();
    </script>
<?php });
