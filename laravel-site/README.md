# Documentation Tonka — site Laravel

Site de documentation du manuel Tonka, construit avec **Laravel 12** (PHP 8.5).
Il lit directement les pages Markdown du dossier `../documentation` du dépôt et
les rend côté serveur avec `league/commonmark` : pas de build front, pas de
Node, aucun contenu dupliqué.

## Ce que le site fournit

- page d'accueil avec hero et sommaire du manuel ;
- chapitres rendus depuis les 18 fichiers Markdown, liens `.md` convertis en URLs ;
- sommaire latéral par parties, sommaire « Sur cette page », navigation précédent/suivant ;
- recherche plein texte côté serveur (`/recherche`) sur les titres et le contenu ;
- coloration syntaxique (highlight.js), bouton « Copier » sur les blocs de code ;
- thème clair/sombre persistant, logo et rouge Tonka (#EA453A), responsive.

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
```

Le site écoute sur http://127.0.0.1:8000. Le chemin des pages Markdown est
configurable via `DOCS_PATH` (par défaut `../documentation` par rapport au
projet Laravel, soit le dossier `documentation/` du dépôt).

## Vérification

```bash
php artisan route:list
curl -I http://127.0.0.1:8000/
curl -I http://127.0.0.1:8000/16-driftql
```

## Réalisation

IDOHOU Moubarack A.
