# Documentation Tonka — site Laravel

Branche **`laravel-doc-tonka`** : version autonome du site de documentation du
manuel Tonka, construite avec **Laravel 12** (PHP 8.5). L'application est à la
racine du dépôt et lit directement les pages Markdown du dossier
`documentation/` : pas de build front, pas de Node, aucun contenu dupliqué.

## Contenu

- `documentation/` — les 18 chapitres du manuel (parties 1 et 2) ;
- le reste de l'arborescence — l'application Laravel qui rend ces pages.

## Ce que le site fournit

- page d'accueil avec hero et sommaire du manuel ;
- chapitres rendus depuis les fichiers Markdown, liens `.md` convertis en URLs ;
- sommaire latéral par parties, sommaire « Sur cette page », navigation précédent/suivant ;
- recherche plein texte côté serveur (`/recherche`) sur les titres et le contenu ;
- coloration syntaxique (highlight.js), bouton « Copier » sur les blocs de code ;
- thème clair/sombre persistant, logo et rouge Tonka (#EA453A), responsive ;
- signature « Réalisation : IDOHOU Moubarack A. ».

## Installation

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan serve
```

Le site écoute sur http://127.0.0.1:8000. Les sessions et le cache utilisent le
pilote `file` (aucune base de données requise). Le chemin des pages Markdown
est détecté automatiquement (`documentation/` à la racine) et peut être forcé
via `DOCS_PATH`.

## Vérification

```bash
php artisan route:list
curl -I http://127.0.0.1:8000/
curl -I http://127.0.0.1:8000/16-driftql
curl "http://127.0.0.1:8000/recherche?q=driftql"
```

## Réalisation

IDOHOU Moubarack A.
