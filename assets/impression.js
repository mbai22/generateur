/* Page imprimable : boutons de la barre et ajustement des textes longs. */
(function () {
    'use strict';

    var imprimer = document.getElementById('btn-imprimer');
    var fermer = document.getElementById('btn-fermer');
    if (imprimer) { imprimer.addEventListener('click', function () { window.print(); }); }
    if (fermer) {
        fermer.addEventListener('click', function () {
            window.close();
            // Si l'onglet n'a pas été ouvert par le site, le navigateur refuse de le fermer : on revient en arrière.
            setTimeout(function () { history.length > 1 ? history.back() : (location.href = 'index.php'); }, 150);
        });
    }

    // Si un texte long risque de toucher le bas de page (sceau, signatures), on réduit sa taille.
    document.fonts.ready.then(function () {
        document.querySelectorAll('.page').forEach(function (page) {
            var texte = page.querySelector('.texte, .bb-texte, .eo-texte');
            var obstacle = page.querySelector('.sceau, .bb-pied, .eo-pied');
            if (!texte || !obstacle) { return; }
            var taille = parseFloat(getComputedStyle(texte).fontSize);
            while (texte.getBoundingClientRect().bottom > obstacle.getBoundingClientRect().top - 6 && taille > 9) {
                taille -= 0.5;
                texte.style.fontSize = taille + 'px';
            }
        });
        // « Télécharger le PDF » : la boîte d'impression s'ouvre seule, le fichier porte déjà le bon nom.
        if (document.body.hasAttribute('data-telecharger')) {
            setTimeout(function () { window.print(); }, 300);
        }
    });
})();
