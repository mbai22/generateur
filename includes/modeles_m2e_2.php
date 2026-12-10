<?php
/*
 * Quatre modèles « modernes » (A4 paysage) :
 *   Moderne bleu · Triangles orange · Bandeau gris et or · Vagues.
 * Même principe que modeles_m2e.php : repère de version <!-- m2e-xxx:vN --> pour la mise à jour automatique.
 */

/** Texte commun à ces modèles (variables entre accolades, blocs facultatifs). */
const TEXTE_ATTESTATION = 'A suivi avec assiduité et achevé avec succès la formation organisée {{periode}}{{#lieu}} à {{lieu}}{{/lieu}}'
    . '{{#duree}}, d\'une durée de {{duree}}{{/duree}}{{#competences}}, portant sur : {{competences}}{{/competences}}.'
    . '{{#mention}} Mention : <b>{{mention}}</b>.{{/mention}}';

/**
 * Médaille « Promotion {{annee}} » en SVG : bord dentelé, anneau, étoiles, rubans facultatifs.
 * $c : dent (bord dentelé), anneau, fond (disque intérieur), texte, etoiles, ruban.
 */
function medaille_svg(array $c, bool $rubans = true): string
{
    $pts = [];
    for ($i = 0; $i < 56; $i++) {
        $r = $i % 2 ? 43.5 : 47;
        $a = M_PI * 2 * $i / 56;
        $pts[] = round(50 + $r * cos($a), 2) . ',' . round(50 + $r * sin($a), 2);
    }
    $hauteur = $rubans ? 132 : 100;
    $svg = '<svg class="medaille" viewBox="0 0 100 ' . $hauteur . '" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">';
    if ($rubans) {
        $svg .= '<polygon points="30,70 47,84 34,130 26,118 14,124" fill="' . $c['ruban'] . '"/>'
              . '<polygon points="70,70 53,84 66,130 74,118 86,124" fill="' . $c['ruban'] . '"/>';
    }
    $etoile = fn($x, $y, $t) => '<text x="' . $x . '" y="' . $y . '" font-size="' . $t . '" text-anchor="middle" fill="' . $c['etoiles'] . '">★</text>';
    $svg .= '<polygon points="' . implode(' ', $pts) . '" fill="' . $c['dent'] . '"/>'
          . '<circle cx="50" cy="50" r="38" fill="' . $c['fond'] . '" stroke="' . $c['anneau'] . '" stroke-width="2.2"/>'
          . '<circle cx="50" cy="50" r="34" fill="none" stroke="' . $c['anneau'] . '" stroke-width="0.6"/>'
          . $etoile(40, 31, 7) . $etoile(50, 29, 9) . $etoile(60, 31, 7)
          . '<text x="50" y="50" text-anchor="middle" font-family="Montserrat, Arial, sans-serif" font-weight="800" font-size="10.5" fill="' . $c['texte'] . '">PROMO</text>'
          . '<text x="50" y="63" text-anchor="middle" font-family="Montserrat, Arial, sans-serif" font-weight="500" font-size="11" fill="' . $c['texte'] . '">{{annee}}</text>'
          . $etoile(42, 76, 6) . $etoile(50, 77, 7) . $etoile(58, 76, 6)
          . '</svg>';
    return $svg;
}

/* ------------------------------------------------------------------ */
/* « Moderne bleu » : fond pointillé, coin en diagonales, médaille      */
/* ------------------------------------------------------------------ */

function modele_moderne_html(): string
{
    $medaille = medaille_svg(['dent' => '#c9a12f', 'anneau' => '#0f3048', 'fond' => '#f4f5f7', 'texte' => '#0f3048',
                              'etoiles' => '#c9a12f', 'ruban' => '#0f3048']);
    $texte = TEXTE_ATTESTATION;
    return <<<HTML
<!-- m2e-moderne:v3 -->
<div class="mb">
  <div class="mb-points g" aria-hidden="true"></div>
  <div class="mb-points d" aria-hidden="true"></div>
  <svg class="mb-coin" viewBox="0 0 120 90" preserveAspectRatio="xMaxYMin meet" aria-hidden="true">
    <polygon points="62,0 120,0 120,58" fill="#c9a12f"/>
    <path d="M44 0 L62 0 L120 58 L120 76 Z" fill="#fff"/>
    <line x1="14" y1="-6" x2="46" y2="26" stroke="#0f3048" stroke-width="16" stroke-linecap="round"/>
  </svg>
  <img class="mb-onape" src="assets/logo-onape.jpg" alt="ONAPE">

  <div class="mb-contenu">
    <img class="mb-logo" src="assets/logo-m2e.png" alt="M2E École Polytechnique">
    <div class="mb-titre">Attestation</div>
    <div class="mb-soustitre">de fin de formation</div>
    <div class="mb-decerne">Cette attestation est décernée à</div>
    <div class="mb-nom">{{nom}}</div>
    <div class="mb-formation">Formation professionnelle en {{formation}}</div>
    <p class="mb-texte">$texte</p>
  </div>
  <div class="mb-medaille">$medaille</div>

  <div class="mb-champ date"><b>{{date_delivrance}}</b><span>Date de délivrance</span></div>
  <div class="mb-champ signature"><b class="script">{{directeur}}</b><span>Le Directeur Général</span></div>
  {{#qr}}<div class="mb-qr">{{qr}}<span>Vérifier<br>l'authenticité</span></div>{{/qr}}
  <div class="mb-numero">N° {{numero}} · Fait à {{lieu_delivrance}}</div>
</div>
HTML;
}

function modele_moderne_css(): string
{
    return <<<'CSS'
.mb { position:absolute; inset:0; background:#f1f4fa; color:#0f3048; font-family:'Montserrat', Arial, sans-serif; overflow:hidden; }
.mb-points { position:absolute; background-image:radial-gradient(circle, #dce4f0 0 0.85mm, transparent 0.95mm); background-size:3.6mm 3.6mm; }
.mb-points.g { left:0; bottom:0; width:120mm; height:120mm; -webkit-mask-image:radial-gradient(circle at 0 100%, #000 15%, transparent 70%); mask-image:radial-gradient(circle at 0 100%, #000 15%, transparent 70%); }
.mb-points.d { right:0; top:0; width:150mm; height:170mm; -webkit-mask-image:radial-gradient(circle at 100% 20%, #000 10%, transparent 68%); mask-image:radial-gradient(circle at 100% 20%, #000 10%, transparent 68%); }
.mb-coin { position:absolute; right:0; top:0; width:120mm; height:90mm; }
.mb-onape { position:absolute; right:14mm; top:12mm; width:27mm; height:27mm; border-radius:50%; background:#fff; object-fit:cover; box-shadow:0 0 0 1.2mm #fff; }
.mb-contenu { position:absolute; left:26mm; top:15mm; width:190mm; }
.mb-logo { width:40mm; display:block; }
.mb-titre { font-weight:800; font-size:50pt; line-height:1; margin-top:9mm; letter-spacing:-0.4mm; }
.mb-soustitre { font-size:12pt; text-transform:uppercase; letter-spacing:3.2mm; margin-top:3mm; }
.mb-decerne { font-size:10pt; font-weight:800; text-transform:uppercase; margin-top:11mm; letter-spacing:0.2mm; }
.mb-nom { font-size:30pt; font-weight:800; color:#1a4a6b; line-height:1.1; margin-top:4mm; max-width:165mm; }
.mb-formation { font-size:11pt; font-weight:800; margin-top:8mm; }
.mb-texte { font-size:9.5pt; line-height:1.5; color:#24384a; margin:2mm 0 0; text-align:justify; }
.mb-medaille { position:absolute; left:196mm; top:40mm; width:40mm; }
.mb-medaille svg { display:block; width:100%; height:auto; }
.mb-champ { position:absolute; bottom:20mm; width:52mm; text-align:center; font-size:8.5pt; text-transform:uppercase; letter-spacing:0.3mm; }
.mb-champ b { display:block; min-height:7mm; font-weight:800; font-size:10pt; border-bottom:0.35mm solid #0f3048; padding-bottom:1.2mm; margin-bottom:1.5mm; }
.mb-champ b.script { font-family:'Great Vibes', cursive; font-weight:400; font-size:18pt; text-transform:none; line-height:1; }
.mb-champ.date { left:26mm; }
.mb-champ.signature { left:186mm; }
.mb-qr { position:absolute; right:14mm; bottom:12mm; display:flex; align-items:center; gap:2mm; font-size:6pt; line-height:1.35; text-transform:uppercase; color:#5b6b7b; text-align:left; }
.mb-qr svg { display:block; width:17mm; height:17mm; background:#fff; padding:0.8mm; }
.mb-numero { position:absolute; left:26mm; bottom:9mm; font-size:7.5pt; color:#7d8b98; letter-spacing:0.3mm; }
CSS;
}

/* ------------------------------------------------------------------ */
/* « Triangles orange » : angle sombre et orange, nom en écriture      */
/* ------------------------------------------------------------------ */

function modele_triangles_html(): string
{
    $medaille = medaille_svg(['dent' => '#c9a12f', 'anneau' => '#fff', 'fond' => '#c9a12f', 'texte' => '#fff',
                              'etoiles' => '#fff', 'ruban' => '#1a4a6b']);
    $texte = TEXTE_ATTESTATION;
    return <<<HTML
<!-- m2e-triangles:v5 -->
<div class="to">
  <svg class="to-deco" viewBox="0 0 297 210" preserveAspectRatio="none" aria-hidden="true">
    <polygon points="176,0 297,0 297,30 232,58" fill="#1a4a6b"/>
    <polygon points="232,58 297,30 297,108" fill="#c9a12f"/>
    <polygon points="232,58 297,108 262,96" fill="#a8842a"/>
    <polygon points="186,16 202,8 202,24" fill="#c9a12f"/>
    <polygon points="208,26 220,33 208,40" fill="#1a4a6b"/>
    <polygon points="226,22 244,32 226,42" fill="#c9a12f"/>
  </svg>
  <img class="to-onape" src="assets/logo-onape.jpg" alt="ONAPE">

  <div class="to-contenu">
    <img class="to-logo" src="assets/logo-m2e.png" alt="M2E École Polytechnique">
    <div class="to-titre">Attestation</div>
    <div class="to-soustitre">de fin de formation</div>
    <div class="to-decerne">Cette attestation est fièrement décernée à</div>
    <div class="to-nom">{{nom_titre}}</div>
    <div class="to-formation">Formation professionnelle en {{formation}}</div>
    <p class="to-texte">$texte</p>
  </div>
  <div class="to-medaille">$medaille</div>

  <div class="to-signature un"><b>{{directeur}}</b><span>Directeur Général</span></div>
  <div class="to-signature deux"><b>Fait à {{lieu_delivrance}}</b><span>le {{date_delivrance}}</span></div>
  {{#qr}}<div class="to-qr">{{qr}}<span>Vérifier l'authenticité</span></div>{{/qr}}
  <div class="to-numero">Attestation N° {{numero}}</div>
</div>
HTML;
}

function modele_triangles_css(): string
{
    return <<<'CSS'
.to { position:absolute; inset:0; background:#f4f4f4; color:#1a4a6b; font-family:'Montserrat', Arial, sans-serif; overflow:hidden; }
.to-deco { position:absolute; inset:0; width:100%; height:100%; }
.to-onape { position:absolute; right:14mm; top:11mm; width:27mm; height:27mm; border-radius:50%; background:#fff; object-fit:cover; box-shadow:0 0 0 1.2mm #fff; }
.to-contenu { position:absolute; left:26mm; top:15mm; width:165mm; }
.to-logo { width:38mm; display:block; }
.to-titre { font-weight:800; font-size:40pt; text-transform:uppercase; line-height:1; margin-top:10mm; letter-spacing:-0.2mm; }
.to-soustitre { font-weight:700; font-size:13pt; text-transform:uppercase; margin-top:1.5mm; }
.to-decerne { font-size:10pt; margin-top:11mm; }
.to-nom { font-family:'Great Vibes', cursive; font-size:40pt; color:#a8842a; line-height:1.15; width:148mm; padding-bottom:1mm; border-bottom:0.4mm solid #1a4a6b; margin-top:3mm; }
.to-formation { font-size:9.5pt; font-weight:800; text-transform:uppercase; margin-top:9mm; }
.to-texte { font-size:9pt; line-height:1.55; color:#555; font-style:italic; margin:2mm 0 0; max-width:148mm; text-align:justify; }
.to-medaille { position:absolute; left:180mm; top:72mm; width:34mm; }
.to-medaille svg { display:block; width:100%; height:auto; }
.to-signature { position:absolute; left:226mm; width:50mm; border-top:0.4mm solid #1a4a6b; padding-top:1.6mm; font-size:9pt; }
.to-signature b { display:block; text-transform:uppercase; font-weight:800; }
.to-signature span { display:block; color:#a8842a; font-size:8.5pt; margin-top:0.5mm; }
.to-signature.un { top:108mm; }
.to-signature.deux { top:140mm; }
.to-qr { position:absolute; left:226mm; bottom:14mm; display:flex; align-items:center; gap:2.5mm; font-size:6pt; text-transform:uppercase; color:#777; letter-spacing:0.2mm; width:50mm; }
.to-qr svg { display:block; width:17mm; height:17mm; background:#fff; padding:0.8mm; }
.to-numero { position:absolute; left:26mm; bottom:10mm; font-size:7.5pt; color:#888; letter-spacing:0.3mm; }
CSS;
}

/* ------------------------------------------------------------------ */
/* « Bandeau gris et or » : bandeau sombre, liseré or, sceau central   */
/* ------------------------------------------------------------------ */

function modele_gris_or_html(): string
{
    $sceau = medaille_svg(['dent' => '#c9a12f', 'anneau' => '#fff', 'fond' => '#c9a12f', 'texte' => '#fff',
                           'etoiles' => '#fff', 'ruban' => '#c9a12f'], false);
    $texte = TEXTE_ATTESTATION;
    return <<<HTML
<!-- m2e-gris-or:v4 -->
<div class="go">
  <header class="go-bandeau">
    <img class="go-logo" src="assets/logo-m2e-blanc.png" alt="M2E École Polytechnique">
    <img class="go-onape" src="assets/logo-onape.jpg" alt="ONAPE">
    <div class="go-titre">Attestation</div>
    <div class="go-soustitre">de fin de formation</div>
  </header>
  <div class="go-lisere" aria-hidden="true"></div>

  <main class="go-corps">
    <div class="go-decerne">Cette attestation est fièrement décernée à</div>
    <div class="go-nom">{{nom_titre}}</div>
    <p class="go-texte">Formation professionnelle en <b>{{formation}}</b>. $texte</p>
    <div class="go-fait">« Fait à {{lieu_delivrance}}, le {{date_delivrance}} »</div>
  </main>

  <div class="go-signature g"><b>{{directeur}}</b><span>Directeur Général</span></div>
  <div class="go-sceau">$sceau</div>
  <div class="go-signature d"><b>{{organisme}}</b><span>N° {{numero}}</span></div>
  {{#qr}}<div class="go-qr">{{qr}}<span>Vérifier</span></div>{{/qr}}
</div>
HTML;
}

function modele_gris_or_css(): string
{
    return <<<'CSS'
.go { position:absolute; inset:0; background:linear-gradient(180deg, #fff, #f1f1f1); color:#16222e; font-family:'Montserrat', Arial, sans-serif; overflow:hidden; }
.go-bandeau { position:absolute; left:0; right:0; top:0; height:56mm; background:#1a4a6b; color:#fff; text-align:center; padding-top:13mm; }
.go-logo { position:absolute; left:16mm; top:12mm; width:36mm; }
.go-onape { position:absolute; right:16mm; top:12mm; width:31mm; height:31mm; border-radius:50%; background:#fff; object-fit:cover; }
.go-titre { font-weight:800; font-size:44pt; text-transform:uppercase; line-height:1; letter-spacing:0.6mm; }
.go-soustitre { font-weight:700; font-size:15pt; text-transform:uppercase; color:#e0c36a; margin-top:2mm; letter-spacing:0.4mm; }
.go-lisere { position:absolute; left:0; right:0; top:57.8mm; height:12mm; background:#c9a12f; }
.go-corps { position:absolute; left:50mm; right:50mm; top:80mm; text-align:center; }
.go-decerne { font-size:9pt; font-weight:800; text-transform:uppercase; letter-spacing:0.3mm; }
.go-nom { font-family:'Great Vibes', cursive; font-size:36pt; line-height:1.2; margin:3mm auto 0; padding:1.5mm 0; width:150mm;
          border-top:0.35mm solid #c9a12f; border-bottom:0.35mm solid #c9a12f; }
.go-texte { font-size:9.2pt; line-height:1.55; color:#4a4a4a; margin:4mm 0 0; }
.go-fait { font-size:9pt; font-weight:800; color:#c9a12f; margin-top:3mm; }
.go-signature { position:absolute; bottom:14mm; width:60mm; text-align:center; border-top:0.4mm solid #c9a12f; padding-top:1.8mm; }
.go-signature b { display:block; font-size:9.5pt; font-weight:800; text-transform:uppercase; }
.go-signature span { display:block; font-size:8.5pt; color:#c9a12f; margin-top:0.5mm; }
.go-signature.g { left:50mm; }
.go-signature.d { right:50mm; }
.go-sceau { position:absolute; left:50%; bottom:10mm; width:28mm; margin-left:-14mm; }
.go-sceau svg { display:block; width:100%; height:auto; }
.go-qr { position:absolute; right:12mm; bottom:10mm; width:17mm; text-align:center; font-size:5.5pt; text-transform:uppercase; color:#a8842a; letter-spacing:0.3mm; }
.go-qr svg { display:block; width:17mm; height:17mm; margin-bottom:0.8mm; }
CSS;
}

/* ------------------------------------------------------------------ */
/* « Vagues » : vagues bleu nuit et orange, texte aligné à droite      */
/* ------------------------------------------------------------------ */

function modele_vagues_html(): string
{
    $medaille = medaille_svg(['dent' => '#c9a12f', 'anneau' => '#e0c36a', 'fond' => '#fff', 'texte' => '#0f3048',
                              'etoiles' => '#c9a12f', 'ruban' => '#0f3048']);
    $texte = TEXTE_ATTESTATION;
    return <<<HTML
<!-- m2e-vagues:v4 -->
<div class="vg">
  <svg class="vg-deco" viewBox="0 0 297 210" preserveAspectRatio="none" aria-hidden="true">
    <defs>
      <linearGradient id="vg-feu" x1="0" y1="0" x2="1" y2="0">
        <stop offset="0" stop-color="#a8842a"/><stop offset=".55" stop-color="#c9a12f"/><stop offset="1" stop-color="#e0c36a"/>
      </linearGradient>
    </defs>
    <path d="M0 50 C40 120 150 118 210 82 C245 62 275 40 297 30 L297 52 C268 68 240 96 200 112 C130 138 40 120 0 80 Z" fill="#f3f3f3"/>
    <path d="M0 38 C25 58 55 76 85 78 C120 80 150 62 178 38 L188 30 C160 70 125 96 85 98 C50 99 22 82 0 66 Z" fill="url(#vg-feu)"/>
    <path d="M0 0 H210 C190 6 170 22 150 40 C125 62 100 74 75 72 C48 70 22 56 0 38 Z" fill="#0f3048" stroke="#fff" stroke-width="1.2"/>
    <path d="M150 40 C170 22 190 6 210 0 H226 C200 8 178 26 158 46 C140 64 118 76 92 79 C118 72 136 54 150 40 Z" fill="#1a4a6b"/>
    <path d="M30 194 C55 178 82 170 102 178 C118 184 132 196 146 210 L118 210 C104 198 86 190 64 194 Z" fill="url(#vg-feu)" stroke="#fff" stroke-width="0.8"/>
    <path d="M0 210 L0 200 C25 192 50 186 70 189 C90 192 106 200 118 210 Z" fill="#0f3048"/>
    <path d="M0 200 C25 192 50 186 70 189 C60 190 40 194 0 206 Z" fill="#1a4a6b"/>
  </svg>

  <div class="vg-titre">Attestation<span>de fin de formation</span></div>
  <img class="vg-m2e" src="assets/logo-m2e-blanc.png" alt="M2E École Polytechnique">
  <img class="vg-logo" src="assets/logo-onape.jpg" alt="ONAPE">

  <div class="vg-contenu">
    <div class="vg-decerne">Fièrement décernée à :</div>
    <div class="vg-nom">{{nom_titre}}</div>
    <div class="vg-formation">Formation professionnelle en {{formation}}</div>
    <p class="vg-texte">$texte</p>
  </div>
  <div class="vg-medaille">$medaille</div>
  {{#qr}}<div class="vg-qr">{{qr}}<span>Vérifier<br>l'authenticité</span></div>{{/qr}}

  <div class="vg-champ date"><b>{{date_delivrance}}</b><span>Date</span></div>
  <div class="vg-champ signature"><b class="script">{{directeur}}</b><span>Le Directeur Général</span></div>
  <div class="vg-numero">N° {{numero}} · Fait à {{lieu_delivrance}}</div>
</div>
HTML;
}

function modele_vagues_css(): string
{
    return <<<'CSS'
.vg { position:absolute; inset:0; background:#fff; color:#1a4a6b; font-family:'Montserrat', Arial, sans-serif; overflow:hidden; }
.vg-deco { position:absolute; inset:0; width:100%; height:100%; }
.vg-m2e { position:absolute; left:12mm; top:10mm; width:32mm; }
.vg-titre { position:absolute; left:48mm; top:19mm; width:110mm; text-align:center; color:#fff; font-weight:800; font-size:32pt;
            text-transform:uppercase; line-height:1; letter-spacing:0.3mm; }
.vg-titre span { display:block; font-weight:500; font-size:14pt; margin-top:2.5mm; letter-spacing:0.5mm; }
.vg-logo { position:absolute; right:22mm; top:34mm; width:30mm; height:30mm; border-radius:50%; background:#fff; object-fit:cover; }
.vg-contenu { position:absolute; right:24mm; top:84mm; width:172mm; text-align:right; }
.vg-decerne { font-size:12pt; font-weight:700; text-transform:uppercase; letter-spacing:0.3mm; }
.vg-nom { font-family:'Great Vibes', cursive; font-size:38pt; color:#a8842a; line-height:1.2; margin-top:2mm; }
.vg-formation { font-size:10pt; font-weight:800; color:#0f3048; margin-top:4mm; }
.vg-texte { font-size:9pt; line-height:1.55; color:#444; margin:1.5mm 0 0; }
.vg-medaille { position:absolute; left:32mm; top:112mm; width:34mm; }
.vg-medaille svg { display:block; width:100%; height:auto; }
.vg-qr { position:absolute; left:76mm; top:122mm; text-align:center; font-size:5.5pt; line-height:1.35; text-transform:uppercase; color:#777; letter-spacing:0.2mm; }
.vg-qr svg { display:block; width:17mm; height:17mm; margin:0 auto 1mm; }
.vg-champ { position:absolute; bottom:24mm; width:54mm; text-align:center; font-size:9pt; font-weight:700; text-transform:uppercase; letter-spacing:0.3mm; }
.vg-champ b { display:block; min-height:7mm; font-size:10pt; border-bottom:0.35mm solid #555; padding-bottom:1.2mm; margin-bottom:1.8mm; }
.vg-champ b.script { font-family:'Great Vibes', cursive; font-weight:400; font-size:18pt; text-transform:none; line-height:1; }
.vg-champ.date { left:150mm; }
.vg-champ.signature { right:24mm; }
.vg-numero { position:absolute; right:24mm; bottom:10mm; font-size:7.5pt; color:#999; letter-spacing:0.3mm; }
CSS;
}

/* ------------------------------------------------------------------ */
/* « Cadre bleu nuit » : cadre sombre, filet or à coins échancrés      */
/* ------------------------------------------------------------------ */

function modele_cadre_html(): string
{
    // Papier : 279 × 192 mm (cadre de 9 mm). Filet or à 5 mm du bord, coins échancrés en quart de cercle.
    $w = 279; $h = 192; $i = 5; $r = 13;
    $filet = "M" . ($i + $r) . " $i H" . ($w - $i - $r) . " A$r $r 0 0 0 " . ($w - $i) . ' ' . ($i + $r)
           . ' V' . ($h - $i - $r) . " A$r $r 0 0 0 " . ($w - $i - $r) . ' ' . ($h - $i)
           . ' H' . ($i + $r) . " A$r $r 0 0 0 $i " . ($h - $i - $r)
           . ' V' . ($i + $r) . " A$r $r 0 0 0 " . ($i + $r) . " $i Z";
    $coins = '';
    foreach ([[0, 0], [$w, 0], [$w, $h], [0, $h]] as [$x, $y]) {
        $coins .= "<circle cx=\"$x\" cy=\"$y\" r=\"14\" fill=\"#1a4a6b\"/>";
    }
    $points = '';
    foreach ([[$i + 4, $i + 4], [$w - $i - 4, $i + 4], [$w - $i - 4, $h - $i - 4], [$i + 4, $h - $i - 4]] as [$x, $y]) {
        $points .= "<circle cx=\"$x\" cy=\"$y\" r=\"1\" fill=\"#c9a12f\"/>";
    }
    $texte = str_replace('la formation organisée', 'la formation professionnelle en <b>{{formation}}</b> organisée', TEXTE_ATTESTATION);
    return <<<HTML
<!-- m2e-cadre:v4 -->
<div class="cn">
  <div class="cn-papier">
    <svg class="cn-deco" viewBox="0 0 $w $h" preserveAspectRatio="none" aria-hidden="true">
      $coins
      <path d="$filet" fill="none" stroke="#c9a12f" stroke-width="0.6"/>
      $points
    </svg>

    <img class="cn-onape" src="assets/logo-onape.jpg" alt="ONAPE">
    <div class="cn-contenu">
      <img class="cn-logo" src="assets/logo-m2e.png" alt="M2E École Polytechnique">
      <div class="cn-titre">Attestation de fin de formation</div>
      <div class="cn-certifions">Nous certifions par la présente que</div>
      <div class="cn-nom">{{nom_titre}}</div>
      <p class="cn-texte">$texte</p>
    </div>

    <div class="cn-signature g"><b>{{directeur}}</b><span>Directeur Général</span></div>
    <div class="cn-sceau">
      <svg viewBox="0 0 100 100" aria-hidden="true">
        <circle cx="50" cy="50" r="47" fill="#fbf6e8" stroke="#c9a12f" stroke-width="1.6"/>
        <circle cx="50" cy="50" r="40" fill="none" stroke="#c9a12f" stroke-width="0.6" stroke-dasharray="1.6 1.6"/>
        <text x="50" y="38" text-anchor="middle" font-size="8" fill="#c9a12f">★ ★ ★</text>
        <text x="50" y="60" text-anchor="middle" font-family="Montserrat, Arial, sans-serif" font-weight="800" font-size="17" fill="#1a4a6b">{{annee}}</text>
        <text x="50" y="73" text-anchor="middle" font-family="Montserrat, Arial, sans-serif" font-weight="600" font-size="6" letter-spacing="0.8" fill="#a8842a">PROMOTION</text>
      </svg>
    </div>
    <div class="cn-signature d"><b>Fait à {{lieu_delivrance}}</b><span>le {{date_delivrance}}</span></div>
    {{#qr}}<div class="cn-qr">{{qr}}</div>{{/qr}}

    <div class="cn-pied g">Identifiant : {{numero}}</div>
    <div class="cn-pied d">Date de délivrance : {{date_delivrance}}</div>
  </div>
</div>
HTML;
}

function modele_cadre_css(): string
{
    return <<<'CSS'
.cn { position:absolute; inset:0; background:#1a4a6b; padding:9mm; }
.cn-papier { position:relative; width:100%; height:100%; background:#fffdf8; overflow:hidden; color:#1a4a6b; font-family:'Montserrat', Arial, sans-serif; }
.cn-deco { position:absolute; inset:0; width:100%; height:100%; }
.cn-contenu { position:absolute; left:30mm; right:30mm; top:13mm; text-align:center; }
.cn-logo { position:absolute; left:-10mm; top:0; width:36mm; }
.cn-onape { position:absolute; right:20mm; top:11mm; width:27mm; height:27mm; border-radius:50%; object-fit:cover; }
.cn-titre { font-family:'Cormorant Garamond', Georgia, serif; font-weight:500; font-size:31pt; line-height:1.1; margin-top:15mm; }
.cn-certifions { font-size:7.5pt; font-weight:600; letter-spacing:0.8mm; text-transform:uppercase; color:#a8842a; margin-top:4mm; }
.cn-nom { font-family:'Great Vibes', cursive; font-size:40pt; line-height:1.2; margin:3mm auto 0; padding-bottom:1mm; width:150mm; border-bottom:0.4mm solid #c9a12f; }
.cn-texte { font-size:9.3pt; line-height:1.55; color:#24384a; margin:4mm auto 0; max-width:180mm; }
.cn-signature { position:absolute; bottom:24mm; width:58mm; text-align:center; font-size:7.5pt; text-transform:uppercase; letter-spacing:0.3mm; }
.cn-signature b { display:block; min-height:7mm; font-size:8.5pt; font-weight:800; border-bottom:0.35mm solid #c9a12f; padding-bottom:1.2mm; margin-bottom:1.3mm; }
.cn-signature span { color:#5b6b7b; }
.cn-signature.g { left:42mm; }
.cn-signature.d { right:42mm; }
.cn-sceau { position:absolute; left:50%; bottom:18mm; width:26mm; margin-left:-13mm; }
.cn-sceau svg { display:block; width:100%; height:auto; }
.cn-qr { position:absolute; right:17mm; bottom:21mm; width:17mm; }
.cn-qr svg { display:block; width:17mm; height:17mm; }
.cn-pied { position:absolute; bottom:10mm; font-size:6.5pt; color:#5b6b7b; letter-spacing:0.3mm; }
.cn-pied.g { left:20mm; }
.cn-pied.d { right:20mm; }
CSS;
}
