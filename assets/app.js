/*
 * Comportements de l'interface. Aucun script n'est écrit dans les pages :
 * la politique de sécurité (CSP) n'autorise que les fichiers de ce site.
 */
(function () {
    'use strict';

    // Confirmation avant une action irréversible : <form data-confirmer="…"> ou <button data-confirmer="…">.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var bouton = e.submitter;
        var message = (bouton && bouton.dataset.confirmer) || form.dataset.confirmer;
        if (message && !window.confirm(message)) {
            e.preventDefault();
        }
    });

    // Aperçus de modèles : une page A4 (1123 px) réduite à la largeur de sa carte.
    var vignettes = document.querySelectorAll('.vignette');
    if (vignettes.length && window.ResizeObserver) {
        var ro = new ResizeObserver(function (entrees) {
            entrees.forEach(function (en) {
                en.target.style.setProperty('--echelle', en.contentRect.width / 1123);
            });
        });
        vignettes.forEach(function (v) { ro.observe(v); });
    }

    // Formulaire de génération : compteur de participants.
    var zone = document.querySelector('textarea[name=participants]');
    var compteur = document.getElementById('compteur');
    if (zone && compteur) {
        var maj = function () {
            var n = zone.value.split(/\r?\n/).filter(function (l) { return l.trim() !== ''; }).length;
            compteur.textContent = n + (n > 1 ? ' participants' : ' participant');
        };
        zone.addEventListener('input', maj);
        maj();
    }

    // Choisir une formation du catalogue remplit l'intitulé, la durée et les modules.
    document.querySelectorAll('input[name=formation_id]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            if (!radio.value) { return; }
            var form = radio.form;
            form.elements.formation.value = radio.dataset.nom;
            form.elements.duree.value = radio.dataset.duree;
            form.elements.competences.value = radio.dataset.competences;
        });
    });
})();

// Bouton « œil » : afficher ou masquer un mot de passe (<button data-afficher="id-du-champ">).
document.querySelectorAll('[data-afficher]').forEach(function (bouton) {
    var champ = document.getElementById(bouton.dataset.afficher);
    if (!champ) { return; }
    bouton.addEventListener('click', function () {
        var visible = champ.type === 'password';
        champ.type = visible ? 'text' : 'password';
        bouton.setAttribute('aria-pressed', String(visible));
        bouton.setAttribute('aria-label', visible ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
        champ.focus();
    });
});

// Listes qui s'enregistrent dès qu'on change la valeur (<select data-envoi-auto>).
document.querySelectorAll('[data-envoi-auto]').forEach(function (champ) {
    champ.addEventListener('change', function () {
        if (champ.form.requestSubmit) { champ.form.requestSubmit(); } else { champ.form.submit(); }
    });
});

// Case « tout sélectionner » : <input type="checkbox" data-tout-cocher="nom-des-cases">.
document.querySelectorAll('[data-tout-cocher]').forEach(function (maitre) {
    var cases = document.querySelectorAll('input[type=checkbox][name="' + maitre.dataset.toutCocher + '"]');
    maitre.addEventListener('change', function () {
        cases.forEach(function (c) { c.checked = maitre.checked; });
    });
});

// Mobile : chaque cellule reçoit le titre de sa colonne (affiché quand les tableaux deviennent des cartes).
document.querySelectorAll('table').forEach(function (table) {
    var titres = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
    if (!titres.length) { return; }
    table.querySelectorAll('tbody tr').forEach(function (tr) {
        Array.prototype.forEach.call(tr.children, function (td, i) { td.setAttribute('data-label', titres[i] || ''); });
    });
});

// Mobile : la feuille « Plus » se ferme quand on choisit un lien ou qu'on appuie sur Échap.
document.querySelectorAll('.m-menu').forEach(function (menu) {
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { menu.open = false; } });
});

// Application installable : enregistre le service (cache des fichiers statiques, page hors connexion).
if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost')) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
}
