# Attestations de fin de formation

Tableau de bord PHP + MySQL pour générer des attestations imprimables (PDF via le navigateur).
Aucune dépendance : PHP 8.1+ et PDO suffisent (Hostinger Business convient).

## Fonctionnement
1. **Modèles** : un modèle = une image de fond (votre attestation vierge, en PNG/JPG) + un calque HTML/CSS
   contenant des variables `{{nom}}`, `{{formation}}`, `{{periode}}`, `{{numero}}`… Le modèle est stocké en base.
2. **Formations** : catalogue M2E (Maçonnerie, Carrelage, Peinture bâtiment, Pavage, Électricité bâtiment) avec durée et modules.
3. **Générer** : cliquer sur une formation (intitulé, durée et modules se remplissent), puis coller les participants :
   un par ligne, mention facultative après un point-virgule (`Fatimé MAHAMAT ; Très bien`) ou deux colonnes Excel.
4. **Imprimer / PDF** : une attestation par page A4 ; le bouton ouvre la boîte d'impression
   (imprimante ou « Enregistrer au format PDF »). Chaque attestation reçoit un numéro unique `ATT-2026-00001`.

## En local
```
php -S localhost:8095 -t .
```
`config.php` utilise SQLite par défaut (fichier `data/attestations.sqlite`). Ouvrir http://localhost:8095 :
la page d'installation crée les tables et le compte administrateur.

## Sur Hostinger
1. hPanel › Bases de données › MySQL : créer une base et un utilisateur.
2. Envoyer les fichiers dans `public_html/` (ou un sous-dossier, ex. `public_html/attestations/`).
3. Créer `config.php` sur le serveur à partir de `config.example.php` :
   `db_driver => 'mysql'`, `db_host => 'localhost'`, nom de base, utilisateur, mot de passe.
4. Ouvrir le site : l'installation se lance, créer le compte administrateur (elle se verrouille ensuite).
5. Activer le SSL (HTTPS) sur le domaine.

Les fichiers `.htaccess` bloquent l'accès direct à `config.php`, `includes/`, `data/` et n'autorisent que les images dans `uploads/`.
