<?php
/*
 * Modèles d'attestation supplémentaires M2E (A4 paysage).
 * Chaque modèle porte un repère de version <!-- m2e-xxx:vN --> : quand le code change de version,
 * le modèle enregistré en base est mis à jour automatiquement (voir migrer_modeles()).
 */

/* ------------------------------------------------------------------ */
/* « Bandeau bleu » : grand bandeau, fanion, motif géométrique         */
/* ------------------------------------------------------------------ */

function modele_bleu_html(): string
{
    return <<<'HTML'
<!-- m2e-bleu:v3 -->
<div class="bb">
  <section class="bb-bandeau">
    <div class="bb-logos">
      <img class="bb-logo" src="assets/logo-m2e-blanc.png" alt="M2E École Polytechnique">
      <img class="bb-onape" src="assets/logo-onape.jpg" alt="ONAPE">
    </div>
    <div class="bb-titre">Attestation</div>
    <div class="bb-soustitre">de fin de formation</div>
    <div class="bb-decerne">Cette attestation est décernée à</div>
    <div class="bb-fanion"><b>Promotion</b><span>{{annee}}</span><small>M2E Polytechnique</small></div>
  </section>

  <section class="bb-corps">
    <div class="bb-nom">{{nom}}</div>
    <div class="bb-formation">Formation professionnelle en {{formation}}</div>
    <p class="bb-texte">A suivi avec assiduité et achevé avec succès la formation organisée {{periode}}{{#lieu}} à {{lieu}}{{/lieu}}{{#duree}}, d'une durée de {{duree}} (20 % de théorie, 80 % de pratique){{/duree}}{{#competences}}, portant sur : {{competences}}{{/competences}}.{{#mention}} Mention : <b>{{mention}}</b>.{{/mention}}</p>

    <div class="bb-pied">
      <div class="bb-champ"><b>{{date_delivrance}}</b><span>Date de délivrance · {{lieu_delivrance}}</span></div>
      <img class="bb-sceau" src="assets/sceau-or.svg" alt="">
      <div class="bb-champ"><b class="bb-signataire">{{directeur}}</b><span>Le Directeur Général</span></div>
    </div>
    <div class="bb-numero">N° {{numero}}</div>
  </section>
  {{#qr}}<div class="bb-qr"><span>Scannez pour<br>vérifier l'authenticité</span>{{qr}}</div>{{/qr}}

  <div class="bb-motif" aria-hidden="true">
    <i class="d-haut bleu"></i><i class="rond or"></i><i class="d-bas clair"></i>
    <i class="carre clair"></i><i class="d-gauche bleu"></i><i class="rond nuit"></i>
    <i class="rond or"></i><i class="quart nuit"></i><i class="carre or"></i>
    <i class="d-droite clair"></i><i class="carre bleu"></i><i class="d-haut or"></i>
    <i class="quart bleu"></i><i class="rond clair"></i><i class="d-bas nuit"></i>
  </div>
</div>
HTML;
}

function modele_bleu_css(): string
{
    return <<<'CSS'
.bb { position:absolute; inset:0; background:#fff; font-family:'Montserrat', Arial, sans-serif; color:#23303b; overflow:hidden; }
.bb-bandeau { position:absolute; left:0; right:0; top:0; height:88mm; background:#1a6fb0; color:#fff; padding:13mm 20mm 0; }
.bb-logos { display:flex; align-items:center; gap:4mm; }
.bb-logo { width:44mm; }
.bb-onape { position:absolute; right:14mm; top:12mm; width:26mm; height:26mm; border-radius:50%; background:#fff; object-fit:cover; z-index:2; }
.bb-titre { font-weight:800; font-size:50pt; line-height:1; margin-top:6mm; letter-spacing:-0.3mm; }
.bb-soustitre { font-size:12pt; letter-spacing:2.2mm; text-transform:uppercase; margin-top:1.5mm; }
.bb-decerne { position:absolute; left:20mm; bottom:7mm; font-size:9.5pt; font-weight:700; text-transform:uppercase; letter-spacing:0.4mm; }
.bb-fanion { position:absolute; top:0; right:50mm; width:38mm; height:58mm; padding-top:11mm; text-align:center; text-transform:uppercase;
             border:0.7mm solid #fff; border-top:0; clip-path:polygon(0 0, 100% 0, 100% 100%, 50% 78%, 0 100%); }
.bb-fanion::after { content:''; position:absolute; left:-0.7mm; right:-0.7mm; bottom:-0.7mm; height:13mm;
                    background:linear-gradient(to top right, transparent 49%, #fff 49% 51%, transparent 51%) left / 50% 100% no-repeat,
                               linear-gradient(to top left, transparent 49%, #fff 49% 51%, transparent 51%) right / 50% 100% no-repeat; }
.bb-fanion b { display:block; font-size:12pt; font-weight:800; border-bottom:0.4mm solid #fff; margin:0 5mm 1.5mm; padding-bottom:1.5mm; }
.bb-fanion span { display:block; font-size:20pt; font-weight:500; line-height:1.1; }
.bb-fanion small { display:block; font-size:6pt; letter-spacing:0.3mm; margin-top:1mm; }

.bb-corps { position:absolute; left:20mm; right:86mm; top:96mm; bottom:0; }
.bb-nom { font-size:30pt; font-weight:500; color:#1a6fb0; line-height:1.1; }
.bb-formation { font-size:12pt; font-weight:700; color:#1a6fb0; margin:5mm 0 2.5mm; }
.bb-texte { font-size:10.5pt; line-height:1.55; color:#4a5560; margin:0; text-align:justify; }
.bb-pied { position:absolute; left:0; right:0; bottom:18mm; display:flex; justify-content:space-between; align-items:flex-end; }
.bb-champ { width:58mm; text-align:center; font-size:8pt; text-transform:uppercase; letter-spacing:0.3mm; color:#56626d; }
.bb-champ b { display:block; min-height:7mm; font-size:10.5pt; color:#23303b; text-transform:uppercase; border-bottom:0.35mm solid #23303b; padding-bottom:1mm; margin-bottom:1.2mm; }
.bb-champ b.bb-signataire { font-family:'Great Vibes', cursive; text-transform:none; font-size:17pt; font-weight:400; }
.bb-sceau { width:20mm; margin-bottom:-4mm; }
.bb-qr { position:absolute; right:20mm; bottom:5mm; display:flex; align-items:center; gap:2.5mm; font-size:6.5pt; line-height:1.35; color:#8a949d; text-align:right; text-transform:uppercase; letter-spacing:0.2mm; }
.bb-qr svg { display:block; width:15mm; height:15mm; }
.bb-numero { position:absolute; left:0; bottom:8mm; font-size:7.5pt; color:#8a949d; letter-spacing:0.3mm; }

.bb-motif { position:absolute; right:20mm; top:96mm; width:54mm; height:92mm; display:grid; grid-template-columns:repeat(3, 1fr); grid-auto-rows:1fr; gap:2mm; }
.bb-motif i { display:block; }
.bb-motif .bleu { background:#1a6fb0; } .bb-motif .nuit { background:#0f3048; } .bb-motif .or { background:#d6a92c; } .bb-motif .clair { background:#8cc4e8; }
.bb-motif .rond { border-radius:50%; }
.bb-motif .d-haut { border-radius:50% 50% 0 0 / 100% 100% 0 0; height:50%; align-self:end; }
.bb-motif .d-bas { border-radius:0 0 50% 50% / 0 0 100% 100%; height:50%; }
.bb-motif .d-gauche { border-radius:100% 0 0 100% / 50% 0 0 50%; width:50%; justify-self:end; }
.bb-motif .d-droite { border-radius:0 100% 100% 0 / 0 50% 50% 0; width:50%; }
.bb-motif .quart { border-radius:100% 0 0 0; }
CSS;
}

/* ------------------------------------------------------------------ */
/* « Élégance or » : blanc, typographie classique, bande à motifs or   */
/* ------------------------------------------------------------------ */

function modele_or_html(): string
{
    return <<<'HTML'
<!-- m2e-or:v3 -->
<div class="eo">
  <div class="eo-bande" aria-hidden="true">
    <i class="h"></i><i class="v"></i><i class="d1"></i><i class="v"></i><i class="h"></i><i class="d2"></i>
    <i class="v"></i><i class="h"></i><i class="d2"></i><i class="h"></i><i class="v"></i><i class="d1"></i>
  </div>

  <div class="eo-contenu">
    <div class="eo-logos">
      <img class="eo-logo" src="assets/logo-m2e.png" alt="M2E École Polytechnique">
      <img class="eo-onape" src="assets/logo-onape.jpg" alt="ONAPE">
    </div>

    <h1 class="eo-titre">Attestation de fin de formation décernée à</h1>
    <div class="eo-nom">{{nom}}</div>
    <p class="eo-texte">Pour avoir suivi avec assiduité la formation professionnelle en <b>{{formation}}</b>, organisée {{periode}}{{#lieu}} à {{lieu}}{{/lieu}}{{#duree}}, d'une durée de {{duree}}{{/duree}}{{#competences}}, portant sur : {{competences}}{{/competences}}.{{#mention}} Mention : <b>{{mention}}</b>.{{/mention}}</p>

    <div class="eo-pied">
      <div class="eo-signature">
        <div class="eo-signataire">{{directeur}}</div>
        <div class="eo-ligne"></div>
        <div class="eo-fonction">Le Directeur Général</div>
        <div class="eo-ecole">M2E École Polytechnique</div>
      </div>
      <div class="eo-sceau">
        <img src="assets/sceau-or.svg" alt="">
        <div>Fait à {{lieu_delivrance}}<br>le {{date_delivrance}}</div>
      </div>
    </div>
    <div class="eo-numero">Attestation N° {{numero}}</div>
  </div>
  {{#qr}}<div class="eo-qr">{{qr}}<span>Vérifier l'authenticité</span></div>{{/qr}}
</div>
HTML;
}

function modele_or_css(): string
{
    return <<<'CSS'
.eo { position:absolute; inset:0; background:#fff; color:#2e2e2e; overflow:hidden; }
.eo-bande { position:absolute; top:0; right:0; bottom:0; width:56mm; display:grid; grid-template-columns:1fr 1fr; grid-auto-rows:1fr; gap:1.6mm;
            padding:1.6mm; background:#fff; }
.eo-bande i { display:block; --o:#c9a24a; }
.eo-bande .h  { background:repeating-linear-gradient(0deg,   var(--o) 0 1.1mm, transparent 1.1mm 2.4mm); }
.eo-bande .v  { background:repeating-linear-gradient(90deg,  var(--o) 0 1.1mm, transparent 1.1mm 2.4mm); }
.eo-bande .d1 { background:repeating-linear-gradient(45deg,  var(--o) 0 1.1mm, transparent 1.1mm 2.6mm); }
.eo-bande .d2 { background:repeating-linear-gradient(-45deg, var(--o) 0 1.1mm, transparent 1.1mm 2.6mm); }

.eo-contenu { position:absolute; left:24mm; right:80mm; top:18mm; bottom:0; }
.eo-logos { display:flex; align-items:center; gap:5mm; }
.eo-logo { width:46mm; }
.eo-onape { position:absolute; right:-67mm; top:-6mm; width:30mm; height:30mm; border-radius:50%; background:#fff; object-fit:cover; box-shadow:0 0 0 1.5mm #fff, 0 0 0 1.9mm #c9a24a; z-index:2; }
.eo-titre { font-family:'Cormorant Garamond', Georgia, serif; font-weight:500; font-size:21pt; text-transform:uppercase; letter-spacing:0.3mm;
            margin:14mm 0 0; padding-bottom:3mm; color:#2e2e2e; position:relative; }
.eo-titre::after { content:''; position:absolute; left:0; bottom:0; width:72mm; height:0.6mm; background:#c9a24a; }
.eo-nom { font-family:'Cormorant Garamond', Georgia, serif; font-weight:700; font-size:27pt; color:#b48a2e; text-transform:uppercase;
          margin:10mm 0 3mm; letter-spacing:0.3mm; }
.eo-texte { font-family:'Montserrat', Arial, sans-serif; font-size:10pt; line-height:1.6; color:#4a4a4a; margin:0; max-width:150mm; text-align:justify; }
.eo-pied { position:absolute; left:0; right:0; bottom:24mm; display:flex; justify-content:space-between; align-items:flex-end; }
.eo-signature { width:62mm; text-align:center; font-family:'Cormorant Garamond', Georgia, serif; }
.eo-signataire { font-family:'Great Vibes', cursive; font-size:22pt; min-height:10mm; line-height:1; color:#2e2e2e; }
.eo-ligne { border-top:0.3mm solid #8a8a8a; margin:1mm 4mm 1.5mm; }
.eo-fonction { font-size:12pt; color:#3d3d3d; }
.eo-ecole { font-size:10pt; color:#6d6d6d; }
.eo-sceau { display:flex; align-items:center; gap:4mm; margin-right:8mm; font-family:'Cormorant Garamond', Georgia, serif; font-size:12pt; color:#3d3d3d; }
.eo-sceau img { width:24mm; }
.eo-qr { position:absolute; right:13mm; bottom:12mm; width:30mm; padding:2.5mm 2.5mm 2mm; background:#fff; border:0.4mm solid #c9a24a; text-align:center;
         font-family:'Montserrat', Arial, sans-serif; font-size:6pt; letter-spacing:0.2mm; text-transform:uppercase; color:#8a7232; z-index:2; }
.eo-qr svg { display:block; width:100%; height:auto; margin-bottom:1.2mm; }
.eo-numero { position:absolute; left:0; bottom:11mm; font-family:'Montserrat', Arial, sans-serif; font-size:7.5pt; color:#9a9a9a; letter-spacing:0.3mm; }
CSS;
}
