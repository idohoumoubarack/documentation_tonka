# 1. Installation et configuration

## 1.1 Prérequis

| Élément | Valeur vérifiée |
|---|---|
| PHP | 8.5.10 CLI, extensions `pdo_mysql`, `mbstring`, `openssl` |
| Base | MariaDB 10.4.32 (MySQL 5.7/8 compatible sur les requêtes utilisées) |
| Composer | Requis pour l'autoload PSR-4 et les paquets `clicalmani/*` |
| Serveur | Apache/Nginx en production ; `php -S` suffit en développement |

Le squelette déclare les paquets suivants (`composer.json`) :

```json
"require": {
    "clicalmani/console": "^2.7.0",
    "clicalmani/database": "^3.3.8",
    "clicalmani/foundation": "^3.4.0",
    "clicalmani/psr": "^1.1.0",
    "clicalmani/routing": "^2.5.0",
    "clicalmani/validation": "^3.2.0",
    "clicalmani/xpower": "^1.2.0"
}
```

L'autoload mappe :

```json
"autoload": {
    "psr-4": {
        "App\\": "app/",
        "Database\\Factories\\": "database/factories/",
        "Database\\Seeders\\": "database/seeders/",
        "Database\\Entities\\": "database/entities/",
        "Test\\": "test/"
    }
}
```

> Conséquence pratique : une entité doit vivre dans `database/entities/` avec le namespace `Database\Entities`, sinon `php tonka migrate:entity` ne la trouvera pas.

---

## 1.2 Créer un projet

```bash
composer create-project clicalmani/tonka mon-projet
cd mon-projet
```

Le dépôt de référence utilisé pour ce manuel est le squelette `clicalmani/tonka` v3.x.

---

## 1.3 Le fichier `.env`

Le fichier `.env` à la racine est lu au démarrage. Exemple fonctionnel (celui du projet de référence) :

```dotenv
APP_NAME = Toncat
APP_ENV = local
APP_KEY = $2y$10$8zSNapYiHYXieT2aItb7C.Uv0T5fbeiA/lg3H/CKghUqWdAOsWWI2
APP_DEBUG = true
APP_URL = localhost:8000

DB_CONNECTION = mysql
DB_HOST = localhost
DB_PORT = 3306
DB_NAME = tonka
DB_USER = root
DB_PASSWORD = ''
DB_TABLE_PREFIX = ''

DB_PROFILING_ENABLED=0
DB_PROFILE_SLOW_QUERIES=0
```

### Points vérifiés

- Les espaces autour de `=` sont acceptés (`APP_NAME = Toncat`).
- `APP_KEY` sert de secret JWT (voir ch. 9) **et** ne doit jamais être versionné en production.
- `php tonka key:generate` régénère une clé (commande listée par `php tonka list`).

### Piège vérifié : `env()` renvoie une chaîne

`config/database.php` lit les options de profilage sans conversion :

```php
'profiling_enabled' => env('DB_PROFILING_ENABLED', true),
'profile_slow_queries' => env('DB_PROFILE_SLOW_QUERIES', true),
```

`env()` renvoie la valeur brute du `.env`. La chaîne `"0"` est **vraie** en PHP. Écrire `DB_PROFILING_ENABLED=0` ne désactive donc pas forcément l'option. Pour un booléen fiable, utilisez `filter_var(env('DB_PROFILING_ENABLED', true), FILTER_VALIDATE_BOOLEAN)` ou `(bool) env(...)` avec une valeur vide.

> Constat par lecture (comportement PHP standard), non déclenché par un test dédié.

---

## 1.4 Les fichiers de configuration

Tous les fichiers sont dans `config/` :

| Fichier | Rôle |
|---|---|
| `app.php` | nom, environnement, debug, URL, timezone, locale, providers, options JSON |
| `auth.php` | algorithme et durée de vie des JWT |
| `broadcasting.php` | canaux de diffusion |
| `cors.php` | origines, méthodes et en-têtes autorisés |
| `database.php` | connexions, profilage, seuil de requête lente |
| `driftql.php` | configuration du langage de requête DriftQL |
| `hashing.php` | algorithme de hachage |
| `mail.php` | transport mail |
| `messenger.php` | files de messages |
| `metrics.php` | métriques |
| `queue.php` | files d'attente |
| `routing.php` | builder de routes par défaut |
| `spark.php` | tâches planifiées |
| `storage.php` | disques de stockage |

### Providers chargés

`config/app.php` contient la liste exécutée au boot :

```php
'providers' => [
    Clicalmani\Core\Providers\ContainerServiceProvider::class,
    Clicalmani\Core\Auth\AuthServiceProvider::class,
    Clicalmani\Core\Providers\HelpersServiceProvider::class,
    Clicalmani\Core\Auth\EncryptionServiceProvider::class,
    Clicalmani\Core\Providers\RouteServiceProvider::class,
    Clicalmani\Core\Providers\LogServiceProvider::class,
    Clicalmani\Core\Providers\ValidationServiceProvider::class,

    App\Providers\SessionServiceProvider::class,
    App\Providers\AppServiceProvider::class,
    App\Providers\RouteServiceProvider::class,
    App\Providers\AuthServiceProvider::class,
],
```

> Vérifié : modifier cette liste change réellement le boot (les providers applicatifs ajoutent session, routes, auth).

### Configuration JSON

`config/app.php` définit aussi les drapeaux JSON :

```php
'json' => [
    'encode' => ['flags' => JSON_UNESCAPED_UNICODE, 'depth' => 512],
    'decode' => [
        'associative' => true,
        'depth' => 512,
        'flags' => JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE
                 | JSON_UNESCAPED_SLASHES | JSON_NUMERIC_CHECK
    ]
],
```

Attention : `JSON_NUMERIC_CHECK` transforme les chaînes numériques en nombres à la **décodage**. Un code postal `"75001"` devient `75001`. À garder en tête pour les API.

> À noter : `response()->json()` n'utilise pas ces drapeaux (voir ch. 5 et 13) ; il encode avec `JSON_PRETTY_PRINT | JSON_NUMERIC_CHECK | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR`.

---

## 1.5 Base de données

### Créer la base

```bash
mysql -uroot -e "CREATE DATABASE tonka CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;"
```

Le projet de référence utilise MariaDB via XAMPP :

```bash
C:/xampp/mysql/bin/mysqld.exe --defaults-file=C:/xampp/mysql/bin/my.ini --standalone
```

### Vérifier la connexion

```bash
php tonka migrate:entity Task --dump tasks-dump
```

Sortie vérifiée (fichier `database/manifests/tasks-dump.sql`) :

```sql
CREATE TABLE IF NOT EXISTS `tasks` (
    `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(191) NOT NULL,
    `body` TEXT NULL,
    `completed` TINYINT(3) NULL DEFAULT '0',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) DEFAULT CHARACTER SET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_520_ci;
```

> Le dossier `database/manifests/` doit exister avant un `--dump`. Sinon le framework tente d'écrire dans un chemin inexistant et lève une `TypeError` (voir ch. 13, défaut n° 14).

---

## 1.6 Démarrer le serveur

Deux options :

```bash
# Option A — serveur PHP intégré avec le routeur du squelette
php -S localhost:8000 server.php

# Option B — commande du framework
php tonka dev
```

La première a été utilisée pour tous les tests de ce manuel. `server.php` à la racine sert de routeur : il réécrit les URL vers `public/index.php`.

Vérification :

```bash
curl -s -o /dev/null -w "%{http_code}\n" http://localhost:8000/
# 200
```

---

## 1.7 Résumé de démarrage

```bash
composer create-project clicalmani/tonka mon-projet
cd mon-projet
# éditer .env (base, APP_KEY, APP_URL)
mysql -uroot -e "CREATE DATABASE mon_projet CHARACTER SET utf8mb4"
php tonka key:generate
php -S localhost:8000 server.php
```

---

[⬅ Index](README.md) · [Suivant : structure et cycle de vie ➡](02-structure-et-cycle-de-vie.md)

*Réalisation : IDOHOU Moubarack A.*
