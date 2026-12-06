# Déploiement en production (Infomaniak, hébergement mutualisé)

Production : https://my-volley.impulsia-web.fr — le serveur récupère la branche `main` par `git pull` en SSH.
La racine web du site doit pointer sur le dossier `public/`.

## 0. Avant tout

- [ ] **Supprimer `public/test.php` du serveur** s'il existe encore : il affiche `phpinfo()` publiquement
      (le `git pull` le supprimera aussi, puisqu'il a été retiré du dépôt).
- [ ] Renseigner les informations légales dans `config/packages/twig.yaml` (éditeur, contact, hébergeur Infomaniak…),
      sinon les pages légales affichent « [À compléter] ».

## 1. Sauvegarder

En SSH, depuis le dossier du site (le mot de passe de la base est demandé, il n'apparaît pas dans l'historique) :

```bash
mkdir -p ~/sauvegardes
mysqldump -h HOTE_MYSQL -u UTILISATEUR -p --single-transaction NOM_BASE > ~/sauvegardes/my-volley-$(date +%Y%m%d-%H%M).sql
cp .env.local ~/sauvegardes/env.local.$(date +%Y%m%d-%H%M)
git rev-parse HEAD > ~/sauvegardes/commit-avant-deploiement.txt
```

(Ou : export complet de la base depuis phpMyAdmin dans le Manager Infomaniak.)

## 2. Vérifier les données (lecture seule, facultatif mais conseillé)

La migration d'intégrité ajoute des clés étrangères : elle échoue si des lignes pointent vers des lignes supprimées.
Dans phpMyAdmin, chaque requête doit renvoyer 0 (sauf `game.service_team_id`, que la migration corrige elle-même) :

```sql
SELECT COUNT(*) FROM point p LEFT JOIN manche m ON m.id = p.manche_id WHERE m.id IS NULL;
SELECT COUNT(*) FROM point p LEFT JOIN team t ON t.id = p.team_id WHERE t.id IS NULL;
SELECT COUNT(*) FROM point p LEFT JOIN player x ON x.id = p.player_id WHERE p.player_id IS NOT NULL AND x.id IS NULL;
SELECT COUNT(*) FROM manche m LEFT JOIN game g ON g.id = m.game_id WHERE g.id IS NULL;
SELECT COUNT(*) FROM team t LEFT JOIN game g ON g.id = t.game_id WHERE g.id IS NULL;
SELECT COUNT(*) FROM game_player gp LEFT JOIN player x ON x.id = gp.player_id WHERE x.id IS NULL;
SELECT COUNT(*) FROM game_player gp LEFT JOIN team t ON t.id = gp.team_id WHERE gp.team_id IS NOT NULL AND t.id IS NULL;
SELECT COUNT(*) FROM game g LEFT JOIN team t ON t.id = g.winner_team_id WHERE g.winner_team_id IS NOT NULL AND t.id IS NULL;
```

## 3. Vérifier `.env.local` sur le serveur

Il n'est pas versionné : il doit exister sur le serveur et contenir au minimum :

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=une-longue-chaine-aleatoire
DATABASE_URL="mysql://UTILISATEUR:MOT_DE_PASSE@HOTE_MYSQL:3306/NOM_BASE?serverVersion=VERSION&charset=utf8mb4"
```

`VERSION` : la version réelle du serveur de base (ex. `8.0.36` pour MySQL, `10.11.6-MariaDB` pour MariaDB),
visible dans phpMyAdmin.

## 4. Mettre à jour le code

```bash
git pull origin main
composer install --no-dev --optimize-autoloader --no-interaction
```

PHP 8.2 minimum (`php -v`). Les outils de test (PHPUnit, PHP 8.4) ne sont pas installés en production.

## 5. Migrer la base

```bash
php bin/console doctrine:migrations:status     # liste ce qui va être appliqué
php bin/console doctrine:migrations:migrate --no-interaction
php bin/console doctrine:schema:validate        # doit répondre « in sync »
```

Migrations apportées par la v2 : rôles du club (admin / coach / joueur, code joueur), tables en InnoDB
avec clés étrangères, identifiant public aléatoire des parties.

## 6. Vider le cache

```bash
php bin/console cache:clear
mkdir -p var/dompdf
```

## 7. Vérifier en ligne

- [ ] `/` affiche la nouvelle page d'accueil, `/match/nouveau` le formulaire de match rapide
- [ ] `/test.php` répond **404**
- [ ] Créer un match rapide : l'adresse est de la forme `/game/` + 24 caractères
- [ ] Marquer quelques points, ouvrir les stats, télécharger le PDF
- [ ] `/login`, `/register`, `/mentions-legales`, `/confidentialite` s'affichent
- [ ] Aucune trace d'erreur Symfony détaillée (le mode debug est bien désactivé)

À savoir : les anciennes adresses numériques des parties (`/game/12`) ne fonctionnent plus.
Les matchs du club restent accessibles depuis la page du club.

## En cas de problème : revenir en arrière

```bash
git checkout $(cat ~/sauvegardes/commit-avant-deploiement.txt)
composer install --no-dev --optimize-autoloader --no-interaction
mysql -h HOTE_MYSQL -u UTILISATEUR -p NOM_BASE < ~/sauvegardes/my-volley-AAAAMMJJ-HHMM.sql
php bin/console cache:clear
```
