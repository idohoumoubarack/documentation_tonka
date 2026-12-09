# 14. Le kit Astro : installation et démarrage

> Partie 2 du manuel. Cette partie couvre le **starter kit Astro** de Tonka : Inertia, DriftQL, `tonka-router` et Spark. Comme pour la partie 1, chaque comportement décrit a été exécuté sur une application réelle.
>
> Vérification effectuée le **4 décembre 2026** sur `ecosysteme/astro`, PHP 8.5.10, MariaDB 10.4.32.

---

## 14.1 Ce qu'est « Astro » chez Tonka

Le dossier `astro` de l'écosystème Tonka n'a **rien à voir** avec le framework JavaScript Astro (astro.build). C'est un **kit de démarrage full-stack** qui assemble :

| Couche | Composant | Version vérifiée |
|---|---|---|
| Noyau PHP | `clicalmani/foundation` | 3.4.3 |
| Base de données | `clicalmani/database` | 3.4.1 |
| Validation | `clicalmani/validation` | 3.3.0 |
| Adaptateur Inertia | `inertia/tonka-adapter` | 1.2.6 |
| Pont de données | `tonka/driftql` | 1.6.2 |
| Routes vers le front | `tonka/spark` | 1.3.1 |
| Front React | React 19, `@inertiajs/react` 2.3.x, Vite 7, Tailwind 4 | — |
| Client DriftQL | `driftql-react` | 1.2.x |
| Routes JS | `tonka-router` | 1.11.8 |
| Build | `tonka-vite-plugin` | 1.32.x |

Le principe : PHP rend une page Inertia, React prend le relais côté navigateur, DriftQL sert de pont CRUD entre React et les modèles Tonka, et Spark transmet les routes nommées au JavaScript.

---

## 14.2 Prérequis

- PHP 8.5 avec `pdo_mysql` ;
- Composer ;
- MariaDB démarrée ;
- Node.js 20+ et npm.

Le kit se trouve dans `ecosysteme/astro`. Toutes les commandes ci-dessous partent de ce dossier.

---

## 14.3 Installation pas à pas

### 1. Dépendances PHP

```bash
composer install
```

Si l'autoload n'est pas généré (installation interrompue), relancer :

```bash
composer dump-autoload
```

### 2. Fichier `.env`

Le kit ne démarre pas sans `APP_KEY` : le fournisseur JWT lève une erreur fatale au boot. Configuration minimale utilisée pour la vérification :

```dotenv
APP_NAME="Tonka Astro"
APP_KEY=$2y$10$8zSNapYiHYXieT2aItb7C.Uv0T5fbeiA/lg3H/CKghUqWdAOsWWI2
APP_URL=http://localhost:8000
ASSET_URL=http://localhost:5173

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=astro
DB_USERNAME=root
DB_PASSWORD=

DRIFTQL_BRIDGE_PUBLIC_KEY=d3597f10e13310490809c832b898445e88face0bb7635b846d1b651f62417a29
```

Deux points importants :

- `APP_KEY` doit être une chaîne non vide ; le kit ne génère pas de clé automatiquement ;
- `DRIFTQL_BRIDGE_PUBLIC_KEY` est un secret de 64 caractères hexadécimaux qui devient le **préfixe d'URL** du pont DriftQL (voir chapitre 16). Il ne doit pas être exposé en production.

### 3. Base de données

```bash
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS astro CHARACTER SET utf8mb4"
```

### 4. Tables système et modèles

```bash
php tonka session:migrate
php tonka migrate:entity User
php tonka migrate:entity AuthAccess
```

`session:migrate` crée la table `sessions`. Sans elle, toute requête web échoue sur `Table 'astro.sessions' doesn't exist`.

`migrate:entity` attend le nom du **modèle** (`User`), pas celui de l'entité (`UserEntity`). Passer `UserEntity` produit `Class "\App\Models\UserEntity" not found`.

Après ces commandes, la base contient `users`, `auth_access` et `sessions`. Pour les mesures de cette partie, `users` a été rempli avec **153 lignes** (dont 3 comptes `admin`).

### 5. Dépendances JavaScript

```bash
npm install
```

### 6. Deux serveurs en développement

```bash
# terminal 1 — PHP
php -S 127.0.0.1:8000 server.php

# terminal 2 — Vite
npm run dev -- --host 127.0.0.1
```

Vite écoute sur `http://127.0.0.1:5173`. La racine `/` de Vite renvoie **404** : c'est normal, le kit n'a pas d'`index.html` (le HTML vient de PHP). Les modules sont bien servis, par exemple `http://127.0.0.1:5173/resources/js/main.tsx` répond **200**.

`GET http://127.0.0.1:8000/` répond **200** et charge les scripts depuis `http://localhost:5173`.

---

## 14.4 Ce que le kit ne fait pas tout seul

Trois réglages sont nécessaires pour que les fonctions annoncées par le kit fonctionnent réellement. Ils sont détaillés au chapitre 18 ; les voici en résumé :

| Problème | Symptôme | Réglage |
|---|---|---|
| Le constructeur de routes DriftQL n'est pas enregistré | Le pont renvoie 404 | Ajouter `\Tonka\DriftQL\RouteBuilder::class` à `config/routing.php` |
| Le modèle utilisateur issu de la session n'est pas hydraté | Fatal `attributeExists() on null` dès qu'on lit `role` | Surcharger `createUser()` dans `App\Providers\AuthServiceProvider` |
| `tonka-router` n'est pas importé par l'entrée React | `window.routesConfig` reste `null` | Ajouter `import 'tonka-router'` dans `resources/js/main.tsx` |

Ces trois correctifs sont appliqués dans le kit livré avec cette partie 2. Les défauts purement `vendor/` restants sont listés au chapitre 18.

---

## 14.5 Le piège de la session

La session Tonka est active dès le boot pour les routes web (celles qui ne commencent pas par le préfixe API). Elle fonctionne, mais le helper `session()` **ne persiste pas** à lui seul :

```php
// NE PERSISTE PAS la valeur : set() écrit la valeur du constructeur (null)
session('user:id', 2);
session('user:id')->set();      // $_SESSION['user:id'] devient null

// Correct : le chaînage transporte la valeur jusqu'à set()
session('user:id', 2)->set();   // $_SESSION['user:id'] = 2
```

Preuve observée : après la première forme, un second appel renvoyait `{"session": null}` ; après la seconde, `{"session": 2}`. C'est un piège d'API, pas un bug de stockage : la session elle-même est bien lue d'une requête à l'autre (même identifiant `tonka-…`, données conservées).

---

## 14.6 Liste de contrôle de démarrage

1. `composer install` terminé, `vendor/autoload.php` présent.
2. `APP_KEY` défini.
3. Base `astro` créée.
4. `sessions` migrée, `users` et `auth_access` migrées.
5. `npm install` terminé.
6. PHP sur `8000`, Vite sur `5173`.
7. `GET /` renvoie 200 et le HTML contient `id='app'` avec `data-page`.
8. Aucun message d'erreur dans la console du navigateur (hors avertissements React DevTools).

Si `GET /` renvoie 200 mais que la page est blanche, lire le **terminal PHP** : Tonka peut renvoyer un statut 200 tout en imprimant une erreur fatale dans le corps de la réponse (voir chapitre 15, §15.5).

*Réalisation : IDOHOU Moubarack A.*
