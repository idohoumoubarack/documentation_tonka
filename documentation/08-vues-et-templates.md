# 8. Vues et templates

Tonka utilise **Twig** avec une extension propre. Les vues vivent dans `resources/views`, avec le suffixe `.twig.php`.

---

## 8.1 Rendre une vue

```php
use function Clicalmani\Core\view;   // ou helper global

public function index()
{
    $tasks = (new Task)->get();
    return view('tasks/index', ['tasks' => $tasks]);
}
```

- `view('tasks/index')` → `resources/views/tasks/index.twig.php` ;
- les `/` et `\` sont normalisés ; le suffixe est ajouté par le `TemplateLoader` ;
- le second argument alimente le contexte Twig.

Le contrôleur peut retourner le résultat tel quel : `RequestController` sait rendre un `ViewInterface`.

### Autres façons

```php
return response()->view('tasks/index', ['tasks' => $tasks]);  // via Response
view('tasks/index')->with('tasks', $tasks);                   // fluide
```

### Données partagées globalement

```php
view()->share('copyright', 'ACME');       // toutes les vues
```

L'extension Twig expose aussi `app.name`, `app.url`, `app.env`, `app.debug`, `app.timezone`.

---

## 8.2 Héritage et blocs

```twig
{# resources/views/base.twig.php #}
<!DOCTYPE html>
<html lang="fr">
<head>
    <title>{% block title %}{% endblock %}</title>
    {% block head %}{% endblock %}
</head>
<body>
    {% block header %}…{% endblock %}
    {% block content %}{% endblock %}
</body>
</html>
```

```twig
{# resources/views/tasks/index.twig.php #}
{% extends "base" %}

{% block title %}Tâches{% endblock %}

{% block content %}
    {% for task in tasks %}
        <a href="/tasks/{{ task.id }}">{{ task.title }}</a>
        {% if task.completed %}Terminée{% else %}En cours{% endif %}
    {% endfor %}
{% endblock %}
```

Points vérifiés :

- l'auto-échappement Twig est actif : `{{ task.title }}` échappe le HTML ;
- `{% if tasks is empty %}` fonctionne sur la `Collection` renvoyée par l'ORM ;
- le filtre `date` est celui de Twig : `{{ task.created_at|date('d/m/Y H:i') }}` ;
- les propriétés du modèle sont accessibles directement (`task.id`, `task.title`).

> **Piège vérifié** : avec `Task::all()` (modèles non hydratés), Twig lève une erreur sur `__isset` de l'entité. Utiliser `(new Task)->get()`.

---

## 8.3 Tags et fonctions Tonka

### `@csrf`

Raccourci **non-Twig**, remplacé à la lecture du template par `TemplateLoader` :

```twig
<form method="POST" action="/tasks">
    @csrf
    …
</form>
```

Produit :

```html
<input type='hidden' name='csrf_token' value='…'>
```

Le middleware `Web` exige ce champ (ou l'en-tête `X-CSRF-Token`) sur tout verbe autre que `GET`/`OPTIONS`. Sans jeton : **403**.

> **Vérifié** : `POST /tasks` sans jeton → 403 ; avec jeton → 302 vers `/tasks`.

`@csrf` est aussi disponible en fonction : `{{ csrf_field() }}` (résultat identique, guillemets doubles) et `{{ csrf_token() }}`.

### Fonctions exposées

`TemplateFunctions` est introspecté au démarrage : chaque méthode publique devient une fonction **et** un filtre Twig.

| Fonction | Rôle |
|---|---|
| `route(...)` | URL d'une route nommée |
| `assets($path)` | URL d'un asset public |
| `session($name)` | valeur de session |
| `config($key, $default)` | valeur de configuration |
| `env($key, $default)` | variable d'environnement |
| `app()` | instance applicative |
| `json($value)` | objet `Json` |
| `csrf_token()` / `csrf_field()` | jeton CSRF |
| `strip_quotes($str)` | retire `'` et `"` |
| `date($format)` | date formatée |
| `parse_template($content, $data)` | remplace des `{{ CLÉ }}` |

Exemple :

```twig
<a href="{{ route('tasks.index') }}">Liste</a>
<link rel="stylesheet" href="{{ assets('/css/app.css') }}">
```

### Tags disponibles

`Kernel::$template_tags` contient :

- `@csrf` (`CSRFTokenField`) ;
- `@if` / `@endif` (`IfTag`, `EndIfTag`) — syntaxe alternative au `{% if %}`.

---

## 8.4 Pages d'erreur

`sendStatus(404)` (et 401/403/500) rend, en mode web :

```php
view($this->status, ['code' => $this->getReasonPhrase()])->render()
```

Donc :

| Statut | Fichier |
|---|---|
| 401 | `resources/views/401.twig.php` |
| 403 | `resources/views/403.twig.php` |
| 404 | `resources/views/404.twig.php` |
| 500 | `resources/views/500.twig.php` |

- si la vue manque, le corps reste vide (`ResourceNotFoundException` avalée) ;
- en mode API, le corps est du JSON : `{"status_code":404,"error_code":"Not Found"}` ;
- les exceptions non gérées passent par `ErrorRenderer` : page `500` en web (avec snippet et trace), JSON `500` en API.

> **Vérifié** : `GET /api/tasks/999` → `404` JSON ; `GET /tasks/999` → page 404.

---

## 8.5 Composers et créateurs

```php
view()->composer('tasks/*', function ($view) {
    $view->with('count', (new Task)->count());
});

view()->create('tasks/index', function ($view) {
    // préparation avant rendu
});
```

Constat par lecture : `Kernel::$composers` / `$creators` sont exécutés dans le constructeur de `View`.

---

## 8.6 Assets

Placez les fichiers dans `public/`. L'helper `assets()` construit l'URL à partir de `APP_URL` :

```twig
<link rel="stylesheet" href="{{ assets('css/app.css') }}">
```

Le projet de référence utilise Tailwind via CDN et un `public/logo.svg`, sans build front.

> `storage:link` existe côté CLI pour exposer `storage` dans `public`. Non testé ici.

---

## 8.7 Correspondance Laravel

| Laravel Blade | Tonka / Twig |
|---|---|
| `resources/views/x.blade.php` | `resources/views/x.twig.php` |
| `@extends('layouts.app')` | `{% extends "base" %}` |
| `@section` / `@yield` | `{% block %}` |
| `@csrf` | `@csrf` (même nom, autre moteur) |
| `{{ $var }}` | `{{ var }}` |
| `@foreach` | `{% for %}` |
| `route('x')` | `route('x')` |
| `asset('…')` | `assets('…')` |
| `view()->share()` | `view()->share()` |

---

[⬅ ORM](07-orm-entites-et-modeles.md) · [Index](README.md) · [Suivant : authentification JWT ➡](09-authentification-jwt.md)

*Réalisation : IDOHOU Moubarack A.*
