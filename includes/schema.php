<?php
/* Création des tables, compatible MySQL (Hostinger) et SQLite (local). */

function creer_schema(PDO $pdo, bool $mysql): void
{
    $id     = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $fk     = $mysql ? 'INT UNSIGNED' : 'INTEGER';
    $suffix = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $texte  = $mysql ? 'MEDIUMTEXT' : 'TEXT';

    $pdo->exec("CREATE TABLE IF NOT EXISTS utilisateurs (
        id $id,
        identifiant VARCHAR(80) NOT NULL UNIQUE,
        mot_de_passe VARCHAR(255) NOT NULL,
        cree_le DATETIME NOT NULL
    )$suffix");

    $pdo->exec("CREATE TABLE IF NOT EXISTS modeles (
        id $id,
        nom VARCHAR(150) NOT NULL,
        orientation VARCHAR(10) NOT NULL DEFAULT 'paysage',
        fond VARCHAR(255) NULL,
        html $texte NOT NULL,
        css $texte NULL,
        cree_le DATETIME NOT NULL,
        modifie_le DATETIME NOT NULL
    )$suffix");

    // Catalogue des formations proposées par l'école.
    $pdo->exec("CREATE TABLE IF NOT EXISTS formations (
        id $id,
        nom VARCHAR(150) NOT NULL,
        duree VARCHAR(80) NULL,
        competences TEXT NULL,
        actif SMALLINT NOT NULL DEFAULT 1,
        cree_le DATETIME NOT NULL
    )$suffix");

    $pdo->exec("CREATE TABLE IF NOT EXISTS lots (
        id $id,
        modele_id $fk NOT NULL,
        formation_id $fk NULL,
        formation VARCHAR(255) NOT NULL,
        competences TEXT NULL,
        date_debut DATE NULL,
        date_fin DATE NULL,
        duree VARCHAR(80) NULL,
        lieu VARCHAR(150) NULL,
        formateur VARCHAR(150) NULL,
        date_delivrance DATE NOT NULL,
        lieu_delivrance VARCHAR(150) NULL,
        cree_par VARCHAR(80) NULL,
        cree_le DATETIME NOT NULL,
        FOREIGN KEY (modele_id) REFERENCES modeles(id),
        FOREIGN KEY (formation_id) REFERENCES formations(id)
    )$suffix");

    $pdo->exec("CREATE TABLE IF NOT EXISTS attestations (
        id $id,
        lot_id $fk NOT NULL,
        numero VARCHAR(40) NULL UNIQUE,
        nom VARCHAR(200) NOT NULL,
        mention VARCHAR(80) NULL,
        jeton VARCHAR(32) NULL,
        cree_le DATETIME NOT NULL,
        FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE
    )$suffix");

    creer_table_tentatives($pdo, $mysql);

    $maintenant = date('Y-m-d H:i:s');

    if (!$pdo->query('SELECT COUNT(*) FROM modeles')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO modeles (nom, orientation, fond, html, css, cree_le, modifie_le) VALUES (?,?,?,?,?,?,?)');
        foreach (modeles_m2e() as $nom => [$html, $css]) {
            $st->execute([$nom, 'paysage', null, $html, $css, $maintenant, $maintenant]);
        }
        $st->execute(['Modèle sobre', 'paysage', null, modele_defaut_html(), modele_defaut_css(), $maintenant, $maintenant]);
    }

    if (!$pdo->query('SELECT COUNT(*) FROM formations')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO formations (nom, duree, competences, actif, cree_le) VALUES (?,?,?,1,?)');
        foreach (formations_m2e() as [$nom, $duree, $competences]) {
            $st->execute([$nom, $duree, implode("\n", $competences), $maintenant]);
        }
    }
}

/** Échecs de connexion, pour bloquer les essais de mots de passe en série. */
function creer_table_tentatives(PDO $pdo, bool $mysql): void
{
    $id = $mysql ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $suffix = $mysql ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
    $pdo->exec("CREATE TABLE IF NOT EXISTS tentatives_connexion (
        id $id,
        ip VARCHAR(45) NOT NULL,
        cree_le DATETIME NOT NULL
    )$suffix");
}

require_once __DIR__ . '/modeles_m2e.php';
require_once __DIR__ . '/modeles_m2e_2.php';

/**
 * Modèles M2E fournis avec l'application : nom => [html, css].
 * Le repère <!-- …:vN --> en tête du HTML sert à mettre à jour les bases existantes.
 */
function modeles_m2e(): array
{
    return [
        'M2E – Attestation officielle' => [modele_m2e_html(), modele_m2e_css()],
        'M2E – Bandeau bleu'           => [modele_bleu_html(), modele_bleu_css()],
        'M2E – Élégance or'            => [modele_or_html(), modele_or_css()],
        'M2E – Moderne bleu'           => [modele_moderne_html(), modele_moderne_css()],
        'M2E – Triangles or'           => [modele_triangles_html(), modele_triangles_css()],
        'M2E – Liseré or'              => [modele_gris_or_html(), modele_gris_or_css()],
        'M2E – Vagues'                 => [modele_vagues_html(), modele_vagues_css()],
        'M2E – Cadre bleu nuit'        => [modele_cadre_html(), modele_cadre_css()],
    ];
}

/** Formations M2E École Polytechnique (d'après les affiches). */
function formations_m2e(): array
{
    return [
        ['Maçonnerie', '3 mois', ['Construction des murs', 'Réalisation des fondations', 'Préparation du béton',
                                  'Lecture de plans simples', 'Respect des normes de sécurité']],
        ['Carrelage', '3 mois', ['Pose au sol et murale', 'Préparation des supports', 'Découpe de carreaux',
                                 'Réalisation des joints', 'Finitions professionnelles']],
        ['Peinture bâtiment', '3 mois', ['Préparation des surfaces', 'Application de peintures et revêtements',
                                         'Utilisation des rouleaux et pistolets', 'Réalisation de finitions impeccables']],
        ['Pavage', '3 mois', ['Pose de pavés', 'Réalisation de trottoirs', 'Construction de terrasses',
                              "Gestion des pentes et de l'évacuation des eaux"]],
        ['Électricité bâtiment', '3 mois', ["Bases de l'électricité", "Circuits d'éclairage", 'Câblage',
                                            'Protections électriques', 'Règles essentielles de sécurité']],
        ['Froid et climatisation', '3 mois', ['Principes du froid et cycle frigorifique', 'Installation de climatiseurs',
                                              'Raccordements frigorifiques et électriques', 'Mise en service et charge en fluide',
                                              'Entretien et dépannage']],
        ['Plomberie sanitaire', '3 mois', ['Lecture de plans de plomberie', 'Pose de canalisations (PVC, PPR, cuivre)',
                                           "Installation d'appareils sanitaires", "Réseaux d'évacuation",
                                           'Recherche et réparation de fuites']],
    ];
}

/**
 * Migrations à exécuter une seule fois : chacune est notée dans la table « migrations »,
 * pour ne jamais recréer ce que l'utilisateur a supprimé ensuite.
 */
function migrations_uniques(): void
{
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (nom VARCHAR(100) NOT NULL PRIMARY KEY, faite_le DATETIME NOT NULL)');
    $faites = $pdo->query('SELECT nom FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $noter = $pdo->prepare('INSERT INTO migrations (nom, faite_le) VALUES (?, ?)');

    // Décembre 2026 : formations Froid et climatisation, Plomberie sanitaire (étudiants de l'Armée de l'Air).
    if (!in_array('formations-froid-plomberie', $faites, true)) {
        $existe = $pdo->prepare('SELECT COUNT(*) FROM formations WHERE nom = ?');
        $ins = $pdo->prepare('INSERT INTO formations (nom, duree, competences, actif, cree_le) VALUES (?,?,?,1,?)');
        foreach (formations_m2e() as [$nom, $duree, $competences]) {
            if (!in_array($nom, ['Froid et climatisation', 'Plomberie sanitaire'], true)) {
                continue;
            }
            $existe->execute([$nom]);
            if (!$existe->fetchColumn()) {
                $ins->execute([$nom, $duree, implode("\n", $competences), date('Y-m-d H:i:s')]);
            }
        }
        noter_migration($noter, ['formations-froid-plomberie', date('Y-m-d H:i:s')]);
    }

    // Décembre 2026 : rôles, partenaires, statuts, annulation, validation, journal.
    if (!in_array('structure-v2', $faites, true)) {
        migrer_structure_v2();
        noter_migration($noter, ['structure-v2', date('Y-m-d H:i:s')]);
    }

    // Décembre 2026 : faute de frappe dans la liste ONAPE importée (Peinture, n° 29).
    if (!in_array('correction-mahamat-ibni', $faites, true)) {
        $pdo->prepare('UPDATE attestations SET nom = ? WHERE nom = ?')->execute(['MAHAMAT IBNI MAHAMAT', 'MAHAMT IBNI MAHAMAT']);
        noter_migration($noter, ['correction-mahamat-ibni', date('Y-m-d H:i:s')]);
    }

    // Décembre 2026 : promotion Armée de l'Air / ONAPE lancée le 02/03/2026, 3 mois de formation.
    if (!in_array('dates-promo-mars-2026', $faites, true)) {
        $debut = '2026-03-02';
        $fin = (new DateTimeImmutable($debut))->modify('+3 months')->format('Y-m-d');   // 2026-06-02
        $st = $pdo->prepare("UPDATE lots SET date_debut = ?, date_fin = ?, duree = '3 mois' WHERE partenaire IN (?, ?)");
        $st->execute([$debut, $fin, "Armée de l'Air", 'ONAPE']);
        journaliser('lot_dates_groupees', $st->rowCount() . " lot(s) Armée de l'Air / ONAPE — du 02/03/2026 au "
            . date('d/m/Y', strtotime($fin)) . ' (3 mois)', 'système');
        noter_migration($noter, ['dates-promo-mars-2026', date('Y-m-d H:i:s')]);
    }

    // Décembre 2026 : lot « Électricité bâtiment » généré à la main, rattaché à la même promotion (début manquant).
    if (!in_array('dates-electricite-mars-2026', $faites, true)) {
        $st = $pdo->prepare("UPDATE lots SET date_debut = '2026-03-02', date_fin = '2026-06-02', duree = '3 mois'
                             WHERE formation = ? AND date_debut IS NULL AND (partenaire IS NULL OR partenaire = '')");
        $st->execute(['Électricité bâtiment']);
        if ($st->rowCount()) {
            journaliser('lot_dates_groupees', $st->rowCount() . ' lot(s) Électricité bâtiment — du 02/03/2026 au 02/06/2026 (3 mois)', 'système');
        }
        noter_migration($noter, ['dates-electricite-mars-2026', date('Y-m-d H:i:s')]);
    }
}

/* ------------------------------------------------------------------ */
/* Modèle officiel M2E (A4 paysage, aux couleurs de l'école)           */
/* ------------------------------------------------------------------ */

function modele_m2e_html(): string
{
    // Mise en page reprise du certificat de référence : cadre sombre, coins dorés étoilés,
    // deux emblèmes ronds, en-tête officiel, texte à champs pointillés, sceau doré à ruban.
    return <<<'HTML'
<!-- m2e:v5 -->
<div class="cert">
  <div class="cert-papier">
    <div class="pointilles"></div>
    <div class="coin hg"><span>★</span></div><div class="coin hd"><span>★</span></div>
    <div class="coin bg"><span>★</span></div><div class="coin bd"><span>★</span></div>

    <div class="embleme gauche"><img src="assets/logo-m2e.png" alt="M2E École Polytechnique"></div>
    <div class="embleme droite"><img src="assets/logo-onape.jpg" alt="ONAPE"></div>

    <header class="entete">
      <div class="pays">République du Tchad</div>
      <div class="ministere">Ministère de la Formation Professionnelle et des Petits Métiers</div>
      <div class="centre">M2E École Polytechnique</div>
      <h1>Attestation de fin de formation</h1>
    </header>

    <div class="texte">
      <p>Le Directeur Général de l'école M2E École Polytechnique certifie que le (la) nommé(e) : <b class="champ nom">{{nom}}</b>
      a participé avec assiduité aux séances de formation professionnelle spécialisée en <b class="champ">{{formation}}</b>
      organisée {{periode}}{{#lieu}} à <b class="champ">{{lieu}}</b>/Tchad{{/lieu}}{{#duree}}, d'une durée de <b class="champ">{{duree}}</b>{{/duree}}{{#competences}},
      comportant les modules suivants : {{competences}}{{/competences}}.{{#mention}} Avec mention : <b class="champ">{{mention}}</b>.{{/mention}}</p>
      <p class="foi">En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.</p>
      <p class="fait">Fait à <b class="champ">{{lieu_delivrance}}</b> le <b class="champ">{{date_delivrance}}</b></p>
    </div>

    <div class="signature recipiendaire"><div class="ligne"></div>Le Récipiendaire</div>

    <img class="sceau" src="assets/sceau-or.svg" alt="">

    <div class="signature directeur">
      <div class="signataire">{{directeur}}</div>
      <div class="ligne"></div>Le Directeur Général
    </div>

    {{#qr}}<div class="qr-bloc">{{qr}}</div>{{/qr}}
    <div class="numero">Enregistrée sous le N° {{numero}}</div>
  </div>
</div>
HTML;
}

function modele_m2e_css(): string
{
    return <<<'CSS'
.cert { position:absolute; inset:0; background:#0f3048; padding:6mm; }
.cert-papier { position:relative; width:100%; height:100%; background:#fff; overflow:hidden;
               font-family:'Times New Roman', Times, serif; color:#1d1d1d; }
.pointilles { position:absolute; inset:6mm; border:0.45mm dashed #a7a7a7; }

/* Coins dorés en équerre, avec étoile */
.coin { position:absolute; width:30mm; height:30mm; }
.coin::before { content:''; position:absolute; inset:0; border:5mm solid #c9a12f; }
.coin::after  { content:''; position:absolute; inset:1.6mm; border:0.5mm solid #fff; }
.coin span { position:absolute; color:#c9a12f; font-size:13pt; line-height:1; }
.coin.hg { top:0; left:0; }  .coin.hg::before, .coin.hg::after { border-right:0; border-bottom:0; }
.coin.hd { top:0; right:0; } .coin.hd::before, .coin.hd::after { border-left:0; border-bottom:0; }
.coin.bg { bottom:0; left:0; } .coin.bg::before, .coin.bg::after { border-right:0; border-top:0; }
.coin.bd { bottom:0; right:0; } .coin.bd::before, .coin.bd::after { border-left:0; border-top:0; }
.coin.hg span { top:7mm; left:7mm; }   .coin.hd span { top:7mm; right:7mm; }
.coin.bg span { bottom:7mm; left:7mm; } .coin.bd span { bottom:7mm; right:7mm; }

/* Emblèmes ronds */
.embleme { position:absolute; top:11mm; width:31mm; height:31mm; border-radius:50%; background:#fff; overflow:hidden;
           display:flex; align-items:center; justify-content:center; box-shadow:0 0 0 0.5mm #d9d9d9; }
.embleme.gauche { left:21mm; } .embleme.droite { right:21mm; }
.embleme.gauche img { width:92%; }
.embleme.droite img { width:100%; height:100%; object-fit:cover; }

/* En-tête */
.entete { position:absolute; top:9mm; left:58mm; right:58mm; text-align:center; }
.pays { font-size:17pt; }
.ministere { font-size:13.5pt; margin-top:1mm; }
.centre { font-family:'Great Vibes', 'Brush Script MT', cursive; font-size:27pt; color:#1a4a6b; margin-top:1.5mm; line-height:1.1; }
.entete h1 { margin:1mm 0 0; font-family:'Montserrat', 'Arial Black', Arial, sans-serif; font-weight:800; font-size:24pt;
             text-transform:uppercase; color:#1a4a6b; letter-spacing:0.2mm; white-space:nowrap; }

/* Texte */
.texte { position:absolute; top:63mm; left:24mm; right:24mm; font-size:13.5pt; line-height:2; text-align:justify; }
.texte p { margin:0 0 2.5mm; }
.champ { font-weight:bold; border-bottom:0.35mm dotted #555; padding:0 1mm; }
.champ.nom { font-size:15pt; }
.foi { margin-top:5mm !important; }
.fait { text-align:right; padding-right:30mm; margin-top:4mm !important; }

/* Signatures et sceau */
.signature { position:absolute; bottom:23mm; width:62mm; text-align:center; font-size:12.5pt; }
.signature .ligne { border-top:0.35mm solid #1d1d1d; margin-bottom:1.5mm; }
.recipiendaire { left:44mm; }
.directeur { right:44mm; }
.signataire { font-family:'Great Vibes', 'Brush Script MT', cursive; font-size:15pt; min-height:6mm; line-height:1; margin-bottom:1mm; }
.sceau { position:absolute; left:50%; bottom:9mm; width:27mm; transform:translateX(-50%); }

.numero { position:absolute; left:24mm; bottom:12mm; font-size:8.5pt; font-weight:bold; }
.qr-bloc { position:absolute; left:24mm; bottom:17mm; width:17mm; }
.qr-bloc svg { display:block; width:100%; height:auto; }
CSS;
}

/* ------------------------------------------------------------------ */
/* Modèle sobre (sans couleurs de marque)                               */
/* ------------------------------------------------------------------ */

function modele_defaut_html(): string
{
    return <<<'HTML'
<div class="cadre">
  <div class="entete">{{organisme}}</div>
  <h1>Attestation de fin de formation</h1>
  <p class="intro">Nous soussignés, {{organisme}}, attestons que</p>
  <p class="nom">{{nom}}</p>
  <p class="texte">a suivi avec assiduité la formation</p>
  <p class="formation">« {{formation}} »</p>
  <p class="texte">qui s'est déroulée {{periode}}{{#lieu}} à {{lieu}}{{/lieu}}{{#duree}}, d'une durée de {{duree}}{{/duree}}.</p>
  {{#mention}}<p class="texte">Mention : <strong>{{mention}}</strong></p>{{/mention}}
  <p class="texte">En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.</p>
  <div class="pied">
    <div class="numero">N° {{numero}}</div>
    <div class="signature">
      Fait à {{lieu_delivrance}}, le {{date_delivrance}}<br>
      <strong>Le Directeur</strong>
    </div>
  </div>
</div>
HTML;
}

function modele_defaut_css(): string
{
    return <<<'CSS'
.cadre { position:absolute; inset:12mm; border:3px double #1a4a6b; padding:14mm 20mm; text-align:center; font-family:Georgia, 'Times New Roman', serif; color:#222; }
.entete { font-size:13pt; letter-spacing:2px; text-transform:uppercase; color:#1a4a6b; }
h1 { font-size:30pt; margin:10mm 0 8mm; color:#1a4a6b; text-transform:uppercase; letter-spacing:1px; }
.intro, .texte { font-size:14pt; margin:3mm 0; }
.nom { font-size:28pt; font-weight:bold; margin:5mm 0; font-style:italic; }
.formation { font-size:18pt; font-weight:bold; margin:4mm 0; }
.pied { position:absolute; left:20mm; right:20mm; bottom:14mm; display:flex; justify-content:space-between; align-items:flex-end; font-size:12pt; }
.signature { text-align:center; min-width:70mm; }
.numero { font-size:10pt; color:#555; }
CSS;
}

/** Enregistre une migration faite ; une autre visite simultanée a pu l'enregistrer juste avant. */
function noter_migration(PDOStatement $noter, array $valeurs): void
{
    try {
        $noter->execute($valeurs);
    } catch (PDOException) {
        // déjà notée : rien à faire
    }
}
