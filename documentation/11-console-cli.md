# 11. Console CLI

L'exécutable est `tonka` à la racine du projet, construit sur **Symfony Console** (`clicalmani/console` **2.7.6**).

```bash
php tonka            # liste des commandes
php tonka list
php tonka help <commande>
php tonka <commande> --help
```

`tonka` charge `vendor/autoload.php`, puis :

```php
(require_once __DIR__ . '/bootstrap/app.php')->handleCommands();
```

---

## 11.1 Commandes disponibles (relevé vérifié)

### Application

| Commande | Rôle |
|---|---|
| `dev` | démarre le serveur web de développement |
| `test` | exécute les contrôleurs de test |
| `key:generate` | génère `APP_KEY` |

### Base de données

| Commande | Rôle |
|---|---|
| `db:clear` | vide la base |
| `db:drop` | supprime une entité (table) |
| `db:entity` | crée une classe d'entité |
| `db:seed` | lance le seeding |
| `db:function`, `db:procedure`, `db:view` | routines SQL |

### Migrations

| Commande | Rôle |
|---|---|
| `migrate:entity` | migre une entité (ou `--dump`) |
| `migrate:fresh` | drop + recrée toutes les tables |
| `migrate:functions`, `migrate:procedures`, `migrate:views` | routines |

### Génération de code (`make:*`)

```
make:command       make:controller    make:entity       make:event
make:event-listener make:factory      make:helper       make:mail
make:middleware    make:migration    make:model        make:notification
make:provider      make:request      make:seeder       make:test
make:validator
```

### Divers

| Commande | Rôle |
|---|---|
| `session:clear`, `session:migrate` | sessions |
| `storage:link` | lien `storage` → `public` |
| `vendor:publish` | publie les configs du vendor |
| `schedule:run`, `scheduler:kill` | planificateur |
| `messenger:consume`, `messenger:migrate`, `messenger:kill`, `messenger:failed:*` | file de messages |
| `event:subscriber` | abonné d'événements |
| `completion` | autocomplétion shell |

> Il n'y a **pas** de `route:list`, `serve`, `tinker` ni `queue:*` (remplacés par `dev`, `messenger:*`).

---

## 11.2 `make:controller`

```bash
php tonka make:controller TaskController
```

Crée `app/Http/Controllers/TaskController.php`. Vérifiez le namespace généré avant d'écrire la suite.

Pour l'API, créez le dossier et la classe à la main ou déplacez le fichier :

```text
app/Http/Controllers/Api/TaskController.php
namespace App\Http\Controllers\Api;
```

---

## 11.3 `make:entity` / `migrate:entity`

```bash
php tonka make:entity Task
php tonka migrate:entity Task
```

- `make:entity` écrit `database/entities/TaskEntity.php` ;
- `migrate:entity` lit l'entité et exécute le `CREATE TABLE`.

### Dump SQL

```bash
mkdir -p database/manifests
php tonka migrate:entity Task --dump tasks-dump
```

Produit `database/manifests/tasks-dump.sql`.

> Le chemin est **toujours** préfixé par `database/manifests` et `.sql` est ajouté. Ne mettez ni chemin absolu ni extension dans `--dump`. Créez le dossier : sinon `fopen` renvoie `false` et l'échec remonte en `TypeError`.

### Altération

```bash
php tonka migrate:entity Task --alter
```

> Non exercé : à valider sur une évolution de schéma réelle.

### Migration complète

```bash
php tonka migrate:fresh
```

> **Dangereux** : supprime les tables. À ne jamais lancer sur une base contenant des données utiles.

---

## 11.4 `key:generate`

```bash
php tonka key:generate
```

Met à jour `APP_KEY` dans `.env`. Cette clé sert aux sessions **et** à la signature JWT : la changer invalide les deux.

---

## 11.5 Commandes personnalisées

```bash
php tonka make:command Hello hello --description="Dit bonjour"
```

Le fichier est créé dans **`app/Commands/Hello.php`** (et non `app/Console/Commands`). Il étend `Clicalmani\Console\Commands\Command` et porte un attribut Symfony :

```php
#[AsCommand(name: 'hello', description: 'Dit bonjour')]
class Hello extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output) : int
    {
        $output->writeln('Bonjour');
        return Command::SUCCESS;
    }
}
```

Exécution :

```bash
php tonka hello
```

> Le libellé `make:command` demande **deux** arguments : le nom de classe et l'identifiant de commande.

---

## 11.6 Serveur de développement

```bash
php tonka dev
```

Équivalent constaté au `php -S localhost:8000 server.php` utilisé dans ce manuel.

> Avec le serveur PHP intégré, une erreur fatale peut renvoyer un **HTTP 200** avec un corps vide ou partiel. Toujours consulter la sortie du terminal, pas seulement le code HTTP, pendant le développement.

---

## 11.7 Tests

```bash
php tonka test
php tonka make:test TaskTest
```

`test` exécute les « contrôleurs de test » du framework, pas PHPUnit par défaut. Les tests HTTP peuvent exploiter `TEST_ENV` : dans ce mode, `JsonResponse::sendJson()` utilise `setContents()` au lieu de `write()`, ce qui facilite les assertions.

> Non utilisé dans le projet de référence ; validation par requêtes réelles à la place.

---

## 11.8 Correspondance Laravel

| Artisan | Tonka |
|---|---|
| `php artisan serve` | `php tonka dev` |
| `php artisan make:model -m` | `make:model` + `make:entity` + `migrate:entity` |
| `php artisan migrate` | `php tonka migrate:entity <Model>` |
| `php artisan migrate:fresh` | `php tonka migrate:fresh` |
| `php artisan key:generate` | identique |
| `php artisan route:list` | absent |
| `php artisan tinker` | absent |
| `php artisan queue:work` | `php tonka messenger:consume` |
| `app/Console/Commands` | `app/Commands` |

---

[⬅ API REST](10-api-rest.md) · [Index](README.md) · [Suivant : projet de référence ➡](12-projet-reference-taches.md)

*Réalisation : IDOHOU Moubarack A.*
