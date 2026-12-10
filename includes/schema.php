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
        cree_le DATETIME NOT NULL,
        FOREIGN KEY (lot_id) REFERENCES lots(id) ON DELETE CASCADE
    )$suffix");

    $maintenant = date('Y-m-d H:i:s');

    if (!$pdo->query('SELECT COUNT(*) FROM modeles')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO modeles (nom, orientation, fond, html, css, cree_le, modifie_le) VALUES (?,?,?,?,?,?,?)');
        $st->execute(['M2E – Attestation officielle', 'paysage', null, modele_m2e_html(), modele_m2e_css(), $maintenant, $maintenant]);
        $st->execute(['Modèle sobre', 'paysage', null, modele_defaut_html(), modele_defaut_css(), $maintenant, $maintenant]);
    }

    if (!$pdo->query('SELECT COUNT(*) FROM formations')->fetchColumn()) {
        $st = $pdo->prepare('INSERT INTO formations (nom, duree, competences, actif, cree_le) VALUES (?,?,?,1,?)');
        foreach (formations_m2e() as [$nom, $duree, $competences]) {
            $st->execute([$nom, $duree, implode("\n", $competences), $maintenant]);
        }
    }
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
    ];
}

/* ------------------------------------------------------------------ */
/* Modèle officiel M2E (A4 paysage, aux couleurs de l'école)           */
/* ------------------------------------------------------------------ */

function modele_m2e_html(): string
{
    return <<<'HTML'
<div class="m2e">
  <div class="coin hg"></div><div class="coin hd"></div><div class="coin bg"></div><div class="coin bd"></div>

  <header class="entete">
    <img class="logo" src="assets/logo-m2e.png" alt="M2E École Polytechnique">
    <div class="etat">
      <div class="pays">République du Tchad</div>
      <div class="devise">Unité – Travail – Progrès</div>
      <div class="sep"></div>
      <div class="ecole">M2E École Polytechnique</div>
      <div class="agrement">Centre de formation professionnelle aux métiers du BTP</div>
    </div>
    <img class="partenaire" src="assets/logo-onape.jpg" alt="ONAPE">
  </header>

  <h1>Attestation de fin de formation</h1>
  <div class="soustitre">Formation professionnelle qualifiante</div>

  <div class="corps">
    <p>Le Directeur Général de <strong>M2E École Polytechnique</strong> atteste que</p>
    <p class="nom">{{nom}}</p>
    <p>a suivi avec assiduité et achevé avec succès la formation professionnelle en</p>
    <p class="formation">{{formation}}</p>
    <p>organisée {{periode}}{{#lieu}} à {{lieu}}{{/lieu}}{{#duree}}, d'une durée de {{duree}} (20 % de théorie, 80 % de pratique){{/duree}}{{#competences}}, portant sur : {{competences}}{{/competences}}.</p>
    {{#mention}}<p class="mention">Mention : <strong>{{mention}}</strong></p>{{/mention}}
    <p class="foi">En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.</p>
  </div>

  <div class="signatures">
    <div class="bloc">
      <div class="ligne"></div>
      <div>Le Récipiendaire</div>
    </div>
    <div class="sceau"><div class="sceau-int"><span>★ ★ ★</span><b>M2E</b><span>Polytechnique</span></div></div>
    <div class="bloc">
      <div class="fait">Fait à {{lieu_delivrance}}, le {{date_delivrance}}</div>
      <div class="ligne"></div>
      <div>Le Directeur Général</div>
    </div>
  </div>

  <div class="numero">Enregistrée sous le N° {{numero}}</div>

  <footer class="bandeau">
    <span>Digangali – 9<sup>e</sup> Arrondissement, N'Djamena</span>
    <span>(+235) 66 30 88 15</span>
    <span>m2e.ecole.polytech@gmail.com</span>
  </footer>
</div>
HTML;
}

function modele_m2e_css(): string
{
    return <<<'CSS'
.m2e { position:absolute; inset:0; font-family:Georgia, 'Times New Roman', serif; color:#1b2333; background:#fff; }
.m2e::before { content:''; position:absolute; inset:7mm; border:2.2mm solid #1a4a6b; }
.m2e::after { content:''; position:absolute; inset:11mm; border:0.5mm solid #c9a12f; }
.coin { position:absolute; width:22mm; height:22mm; z-index:2; }
.coin.hg { top:7mm; left:7mm; background:linear-gradient(135deg, #c9a12f 50%, transparent 50%); }
.coin.hd { top:7mm; right:7mm; background:linear-gradient(225deg, #c9a12f 50%, transparent 50%); }
.coin.bg { bottom:7mm; left:7mm; background:linear-gradient(45deg, #c9a12f 50%, transparent 50%); }
.coin.bd { bottom:7mm; right:7mm; background:linear-gradient(315deg, #c9a12f 50%, transparent 50%); }

.entete { position:absolute; top:15mm; left:22mm; right:22mm; display:flex; align-items:center; justify-content:space-between; z-index:3; }
.logo { width:52mm; height:auto; }
.etat { text-align:center; font-family:Arial, Helvetica, sans-serif; }
.pays { font-size:12pt; font-weight:bold; text-transform:uppercase; letter-spacing:1px; color:#1a4a6b; }
.devise { font-size:9pt; font-style:italic; color:#555; }
.sep { width:30mm; height:0.6mm; background:#c9a12f; margin:2mm auto; }
.ecole { font-size:13pt; font-weight:bold; color:#1a4a6b; }
.agrement { font-size:8.5pt; color:#555; }
.partenaire { width:26mm; height:26mm; border-radius:50%; object-fit:contain; }

h1 { position:absolute; top:44mm; left:0; right:0; margin:0; text-align:center; font-family:Arial, Helvetica, sans-serif;
     font-size:27pt; font-weight:900; text-transform:uppercase; letter-spacing:1.5px; color:#1a4a6b; }
.soustitre { position:absolute; top:56.5mm; left:0; right:0; text-align:center; font-family:Arial, Helvetica, sans-serif;
             font-size:11pt; color:#c9a12f; font-weight:bold; letter-spacing:3px; text-transform:uppercase; }

.corps { position:absolute; top:64mm; left:30mm; right:30mm; text-align:center; font-size:12pt; line-height:1.4; }
.corps p { margin:1.2mm 0; }
.nom { font-size:24pt; font-weight:bold; font-style:italic; color:#1a4a6b; margin:2mm auto !important;
       display:inline-block; padding:0 10mm 1mm; border-bottom:0.6mm solid #c9a12f; }
.formation { font-family:Arial, Helvetica, sans-serif; font-size:17pt; font-weight:bold; color:#c9a12f; text-transform:uppercase; letter-spacing:1px; }
.mention { font-size:13pt; }
.foi { font-style:italic; margin-top:2.5mm !important; }

.signatures { position:absolute; left:30mm; right:30mm; bottom:25mm; display:flex; justify-content:space-between; align-items:flex-end;
              font-family:Arial, Helvetica, sans-serif; font-size:11pt; font-weight:bold; color:#1a4a6b; }
.bloc { width:70mm; text-align:center; }
.fait { font-weight:normal; color:#1b2333; font-family:Georgia, serif; margin-bottom:10mm; }
.ligne { border-top:0.4mm solid #1b2333; margin:0 6mm 1.5mm; }
.bloc:first-child .ligne { margin-top:18mm; }
.sceau { width:28mm; height:28mm; border-radius:50%; background:radial-gradient(circle, #e2c26a 0 55%, #c9a12f 56% 100%);
         display:flex; align-items:center; justify-content:center; box-shadow:0 0 0 1mm #fff, 0 0 0 1.6mm #c9a12f; }
.sceau-int { width:21mm; height:21mm; border-radius:50%; border:0.4mm dashed #1a4a6b; display:flex; flex-direction:column;
             align-items:center; justify-content:center; color:#1a4a6b; font-family:Arial, sans-serif; line-height:1.1; }
.sceau-int b { font-size:12pt; }
.sceau-int span { font-size:5.5pt; text-transform:uppercase; }

.numero { position:absolute; left:0; right:0; text-align:center; bottom:20.5mm; font-family:Arial, sans-serif; font-size:8.5pt; color:#555; }
.bandeau { position:absolute; left:11.5mm; right:11.5mm; bottom:11.5mm; height:8mm; background:#1a4a6b; color:#fff;
           display:flex; justify-content:center; gap:12mm; align-items:center; font-family:Arial, sans-serif; font-size:8.5pt; z-index:1; }
.bandeau sup { font-size:6pt; }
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
