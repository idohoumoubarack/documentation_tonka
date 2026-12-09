# Documentation Tonka

Manuel en français du framework PHP **Tonka** (noyau 3.4.x) et du kit Astro
(Inertia, DriftQL, tonka-router, Spark), vérifié à l'exécution sur PHP 8.5.10
et MariaDB 10.4.32 les 3 et 4 décembre 2026.

Réalisation : **IDOHOU Moubarack A.**

## Contenu

- `documentation/` — source du manuel, 18 chapitres Markdown.
  - Partie 1 — Tonka (chapitres 01 à 13)
  - Partie 2 — Kit Astro (chapitres 14 à 18)
- `laravel-site/` — site Laravel 12 qui rend le manuel côté serveur (recommandé).
- `site/` — site VitePress équivalent, thème rouge Tonka #EA453A.

## Site Laravel

Laravel lit directement `../documentation/*.md` : aucun contenu n'est dupliqué,
aucun build front n'est nécessaire.

```bash
cd laravel-site
composer install
cp .env.example .env
php artisan key:generate
php artisan serve          # http://127.0.0.1:8000
```

Fonctionnalités : sommaire par parties, sommaire de page, recherche
(`/recherche`), coloration syntaxique, bouton « Copier », thème clair/sombre.

## Site VitePress

```bash
cd site
npm install
npm run dev        # http://127.0.0.1:4173
```

`npm run dev` exécute d'abord `sync.mjs`, qui copie `../documentation/*.md`
dans `site/src/` et régénère la page d'accueil. Les pages de `site/src/` ne
sont donc pas versionnées : elles sont reconstruites à chaque démarrage.

```bash
cd site
npm run build      # génère site/.vitepress/dist
npm run preview
```
