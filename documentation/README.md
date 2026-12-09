# Documentation Tonka — édition vérifiée

> Manuel de référence du framework **Tonka**, rédigé en français et inspiré de la structure de la documentation Laravel.
>
> Contrairement à la documentation historique (`docs/`, générée pour des versions antérieures), **chaque comportement décrit ici a été exécuté** sur une application réelle : le projet de tâches livré avec ce manuel.
>
> Date de vérification : **3–4 décembre 2026** (partie 1 : noyau Tonka ; partie 2 : kit Astro).
>
> Réalisation : **IDOHOU Moubarack A.**

---

## Versions couvertes

| Composant | Version vérifiée |
|---|---|
| `clicalmani/foundation` | **3.4.3** |
| `clicalmani/database` | **3.4.1** |
| `clicalmani/console` | **2.7.6** |
| `clicalmani/routing` | **2.5.2** |
| `clicalmani/validation` | **3.3.0** |
| `clicalmani/psr` | **1.1.3** |
| `clicalmani/xpower` (XDT) | **1.2.8** |
| `inertia/tonka-adapter` | **1.2.6** |
| `tonka/driftql` | **1.6.2** |
| `tonka/spark` | **1.3.1** |
| `tonka-router` (npm) | **1.11.8** |
| `driftql-react` (npm) | **1.2.x** |
| `@inertiajs/react` (npm) | **2.3.x** |
| React / Vite / Tailwind | **19.2** / **7.3** / **4.3** |
| PHP | **8.5.10** (CLI, `pdo_mysql`) |
| Base de données | **MariaDB 10.4.32** (XAMPP) |
| Serveur de test | `php -S localhost:8000 server.php` |

---

## Périmètre de la vérification

Le projet de référence `tonka/` (application de gestion de tâches) a servi de banc d'essai. Ont été exécutés et observés :

- démarrage de l'application et boot des fournisseurs de services ;
- routage web et API, routes nommées, groupes, préfixe `/api` ;
- middlewares : pile globale, alias, middleware de route, middleware de groupe, CSRF, API key, JWT ;
- contrôleurs : injection de dépendances, liaison implicite de modèle, réponses JSON, redirections, erreurs 404 ;
- validation : `Validator::make`, niveaux d'erreur, codes 422 ;
- ORM : entité, migration, modèle, création, lecture, mise à jour, suppression ;
- vues Twig (`.twig.php`), formulaires et jeton CSRF ;
- CLI : liste des commandes, `migrate:entity`, dump SQL.

### Partie 2 — le kit Astro

Le starter `ecosysteme/astro` (à ne pas confondre avec le framework JavaScript Astro) a été installé et exécuté sur une base de 153 utilisateurs :

- démarrage du kit : dépendances, `.env`, sessions, migrations d'entités, Vite ;
- Inertia : HTML initial, requête `X-Inertia` JSON, props partagées, assets Vite, version ;
- DriftQL : enregistrement du constructeur de routes, whitelist, session + CSRF, politiques par rôle, lecture, création, mise à jour, suppression ;
- `tonka-router` / Spark : payload `data-routes`, filtrage `only`, politique d'exposition, API `route()` / `current()` / `currentUrl()` dans le navigateur ;
- correctifs d'application nécessaires pour rendre ces fonctions opérationnelles.

> **Important** — Plusieurs défauts du framework ont été rencontrés. Ils ne sont pas cachés : le chapitre [13 — Défauts constatés et correctifs](13-defauts-constates-et-correctifs.md) documente chaque symptôme, sa cause, le correctif appliqué localement dans `vendor/` et la recommandation à porter en amont. Ces correctifs `vendor/` **seront écrasés par un `composer update`** ; ils doivent être considérés comme des rustines de vérification, pas comme un fork.

---

## Table des matières

1. [Installation et configuration](01-installation-et-configuration.md)
2. [Structure du projet et cycle de vie d'une requête](02-structure-et-cycle-de-vie.md)
3. [Routage](03-routage.md)
4. [Middlewares](04-middlewares.md)
5. [Contrôleurs, requêtes et réponses](05-controleurs-requetes-reponses.md)
6. [Validation](06-validation.md)
7. [ORM : entités, modèles et requêtes](07-orm-entites-et-modeles.md)
8. [Vues et templates Twig](08-vues-et-templates.md)
9. [Authentification JWT](09-authentification-jwt.md)
10. [Construire une API REST](10-api-rest.md)
11. [Console et outillage CLI](11-console-cli.md)
12. [Le projet de référence « tâches »](12-projet-reference-taches.md)
13. [Défauts constatés et correctifs](13-defauts-constates-et-correctifs.md)

### Partie 2 — Astro

14. [Le kit Astro : installation et démarrage](14-kit-astro-installation.md)
15. [Inertia dans Tonka](15-inertia.md)
16. [DriftQL : le pont de données](16-driftql.md)
17. [tonka-router et Spark](17-tonka-router-et-spark.md)
18. [Kit Astro : correctifs et annexe de reproduction](18-kit-astro-correctifs.md)

---

## Correspondance Laravel ↔ Tonka

Tonka reprend beaucoup de conventions Laravel, avec des noms et des mécanismes différents. Ce tableau sert de boussole.

| Concept Laravel | Équivalent Tonka | Remarque |
|---|---|---|
| `routes/web.php` | `routes/web.php` | Identique |
| `routes/api.php` | `routes/api.php` | Chargé uniquement si l'URL commence par `api` |
| `Route::get()` | `Route::get()` | Même façade `Clicalmani\Core\Support\Facades\Route` |
| `Route::resource()` | `Route::resource()` / `Route::apiResource()` | Paramètre nommé au singulier : `:task` |
| Route model binding | Binding implicite via `InjectResource` | Nécessite une route *resource* |
| `app/Http/Middleware` | `app/Http/Middlewares` | Pluriel |
| `Kernel::$middleware` | `Kernel::$middleware` | Sert surtout de **registre d'alias** (voir ch. 4) |
| `$request->validate()` | `Validator::make(...)` ou `#[AsValidator]` | `Request::validate()` ignore son argument (bug) |
| Eloquent Model | `Clicalmani\Database\Factory\Models\Elegant` | Approche *entity-first* |
| Migration | Entité + `php tonka migrate:entity` | Pas de fichiers de migration classiques |
| Blade | Twig (`.twig.php`) | Balises `{{ }}`, `{% %}`, `@csrf` |
| `artisan` | `php tonka` | Console Symfony |
| `php artisan serve` | `php tonka dev` ou `php -S … server.php` | Les deux existent |
| Sanctum / Passport | JWT natif (`AuthServiceProvider`, `JWTAuth`) | Voir ch. 9 |

---

## Comment lire ce manuel

- Les blocs **Vérifié** signalent un comportement observé par exécution (requête HTTP, commande CLI, test en base).
- Les blocs **Constat par lecture** signalent une conclusion tirée du code source, non déclenchée à l'exécution.
- Les chemins de fichiers sont relatifs à la racine du projet `tonka/`.
- Les extraits de code sont ceux du projet de référence, pas des exemples théoriques.
