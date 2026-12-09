# 4. Middlewares

## 4.1 Deux couches distinctes

Tonka mélange deux notions qu'il faut absolument séparer :

1. **Le registre d'alias** — `App\Http\Kernel::$middleware['web'|'api']`, fusionné dans `config('http')`. Il sert à résoudre un nom (`'tokenizer'`) vers une classe.
2. **Les piles globales exécutées** — `Web::getGlobals()` / `Api::getGlobals()`, qui ne contiennent par défaut que les alias `'web'` et `'api'` (les middlewares cœur).

### Conséquence vérifiée

Déclarer un middleware dans `App\Http\Kernel` :

```php
protected array $middleware = [
    'api' => [
        'tokenizer' => \App\Http\Middlewares\Tokenizer::class,
    ],
];
```

…le rend **résolvable** (`Route::middleware('tokenizer')` fonctionne), mais **ne l'exécute pas globalement**. Test : avec cette déclaration seule, `GET /api/me` sans jeton renvoyait `200`.

> C'est un écart majeur avec Laravel, où `Kernel::$middleware` est la pile globale. Dans Tonka 3.x, la pile réellement exécutée est statique.

### Piles réellement exécutées

```php
// vendor/clicalmani/foundation/src/Http/Middlewares/Middleware.php
protected static array $globals = [
    'api' => ['api'],
    'web' => ['web']
];
```

Ces alias pointent, via `config('http.<gateway>')`, vers :

- `Clicalmani\Core\Http\Middlewares\Web` (CSRF, etc.) ;
- `Clicalmani\Core\Http\Middlewares\Api` (API sans CSRF).

---

## 4.2 Résolution d'un middleware

```text
Route::middleware('tokenizer')
        │
        ▼
MiddlewareAccessor::getMiddleware('tokenizer')
        │
        ├─ class_exists('tokenizer') ? non
        │
        ├─ ServiceProvider::getProvidedMiddleware(Route::gateway(), 'tokenizer')
        │       └─ config("http.api.tokenizer")  →  App\Http\Middlewares\Tokenizer
        │
        └─ exists() : is_subclass_of($class, Middleware::class)
                ├─ vrai → instanciation
                └─ faux → null → MiddlewareNotFoundException
```

### Piège vérifié n° 1 : la classe doit étendre `Middleware`

`MiddlewareAccessor::exists()` :

```php
return is_subclass_of($this->className, Middleware::class);
```

Un middleware qui étend `JWTAuth` (qui étend lui-même `AuthServiceProvider`) **n'est pas** un sous-type de `Middleware`. Le squelette livrait pourtant un `Tokenizer extends JWTAuth` : résultat, `Unknown middleware tokenizer specified`.

Correctif appliqué (voir ch. 13) : faire étendre `Middleware` à `Tokenizer` et déléguer la vérification JWT à `AuthServiceProvider`.

### Piège vérifié n° 2 : le middleware doit être résolu avant d'être utilisé

L'alias n'existe que si `HttpKernel::register()` a été exécuté **avant** le chargement de `routes/api.php`. C'est le cas dans le flux normal (`Application::boot()` → `addKernel()` → providers). Si vous incluez un fichier de routes manuellement trop tôt, l'alias sera introuvable.

> Vérifié : `config('http.api.tokenizer')` valait bien la classe au moment du chargement de `routes/api.php`.

---

## 4.3 Écrire un middleware

```bash
php tonka make:middleware ApiKey
```

Structure minimale :

```php
namespace App\Http\Middlewares;

use Clicalmani\Core\Http\Middlewares\Middleware;
use Clicalmani\Core\Http\RedirectInterface;
use Clicalmani\Core\Http\RequestInterface;
use Clicalmani\Core\Http\ResponseInterface;

class ApiKey extends Middleware
{
    public function handle(
        RequestInterface $request,
        ResponseInterface $response,
        \Closure $next
    ) : ResponseInterface|RedirectInterface {
        if ($request->header('X-Api-Key') === env('API_KEY', 'secret')) {
            return $next();
        }

        return $response->status(401)->json(['error' => 'Invalid API key']);
    }

    public function boot() : void
    {
        // routes à enregistrer avec ce middleware, si utilisé comme « gate »
    }
}
```

> **Vérifié** : sans en-tête → `401 {"error":"Invalid API key"}` ; avec `X-Api-Key: secret` → `200 {"pong":true}`.

### Middleware JWT (alias)

```php
class Tokenizer extends Middleware
{
    public function handle(RequestInterface $request, ResponseInterface $response, \Closure $next)
        : ResponseInterface|RedirectInterface
    {
        $payload = (new AuthServiceProvider())->verifyToken($request->bearerToken());

        if (false !== $payload) return $next();

        return $response->unauthorized();   // 401
    }

    public function boot() : void
    {
        if (file_exists(routes_path('/auth.php'))) {
            include_once routes_path('/auth.php');
        }
    }
}
```

Déclaration de l'alias dans `App\Http\Kernel` :

```php
'api' => [
    'tokenizer' => \App\Http\Middlewares\Tokenizer::class,
],
```

Utilisation sur un groupe :

```php
Route::group(function () {
    Route::get('/me', fn () => response()->json(['ok' => true]));
})->middleware('tokenizer');
```

> **Vérifié** : sans `Authorization` → `401` ; avec un JWT valide → `200`.

---

## 4.4 Middleware inline

Une classe complète peut être passée directement :

```php
Route::get('/ping', fn () => response()->json(['pong' => true]))
    ->middleware(ApiKey::class);
```

La résolution passe par `class_exists()` puis le même contrôle `is_subclass_of(..., Middleware::class)`.

> **Vérifié** : avec/sans clé, statuts `200`/`401` conformes.

---

## 4.5 CSRF : le middleware `Web`

Le gateway `web` applique `Clicalmani\Core\Http\Middlewares\Web` :

```php
public function handle(RequestInterface $request, ResponseInterface $response, \Closure $next)
{
    if (!in_array($request->getMethod(), ['get', 'options'])
        && FALSE === $request->checkCSRFToken()) {

        if (defined('TEST_ENV')) {
            return $response->status(422)->json(['error' => 'CSRF token mismatch']);
        }

        return $response->forbidden();   // 403
    }

    return $next($request, $response);
}
```

### Fournir le jeton

- champ de formulaire : `csrf_token` ;
- en-tête HTTP : `X-CSRF-Token` ;
- dans Twig : balise `@csrf` (voir ch. 8).

### Vérifications

| Requête | Résultat observé |
|---|---|
| `GET /tasks/create` | `200`, cookie de session + champ `csrf_token` caché |
| `POST /tasks` sans jeton | **403** |
| `POST /tasks` avec jeton + cookie | **302** vers `/tasks`, ligne créée en base |
| `POST /api/tasks` (gateway api) | pas de CSRF, `201` |

### Détail utile

`Request::checkCSRFToken()` lit d'abord l'en-tête `X-CSRF-Token`, sinon le champ `csrf_token`, et le compare à `csrf_token()` (session). La session doit donc être démarrée et le cookie renvoyé par le client.

---

## 4.6 Gateway API

`Clicalmani\Core\Http\Middlewares\Api` ne fait pas de CSRF. Il peut néanmoins servir de point d'ancrage pour des middlewares globaux API (CORS, throttling…). Le CORS est déjà appliqué par le provider de routes : les réponses observées contenaient

```text
Access-Control-Allow-Origin: *
Access-Control-Allow-Credentials:
Access-Control-Max-Age: 86400
```

---

## 4.7 Ordre et arrêt

1. middlewares déclarés sur la route (ordre de déclaration) ;
2. middlewares globaux (`Web::getGlobals()` ou `Api::getGlobals()`) ;
3. premier statut ≠ 200 → arrêt immédiat.

> **Vérifié** : un `POST /tasks` sans CSRF renvoie `403` et le contrôleur n'est jamais appelé (aucune ligne créée).

---

## 4.8 Rendre un middleware réellement global

Deux approches :

- **Route/groupes** : `Route::group(...)->middleware('alias')` — recommandé, explicite.
- **Pile statique** : appeler `Web::getGlobals()` / `Api::getGlobals()` ne suffit pas ; il faut modifier les tableaux statiques. L'API expose `Middleware::web([...])` et `Middleware::api([...])` comme méthodes d'instance, à appeler depuis un provider si vous voulez ajouter des globaux.

> Constat par lecture ; non exercé dans le projet de référence.

---

## 4.9 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `Kernel::$middleware` global | **registre d'alias**, pas une pile globale |
| `$middlewareGroups` | groupes `web` / `api` statiques + alias |
| `$routeMiddleware` | alias dans `Kernel` via `config('http.<gateway>')` |
| `$request->session()->token()` | `csrf_token()` (session) |
| `@csrf` | `@csrf` (tag Twig) |
| `ValidateCsrfToken` | `Clicalmani\Core\Http\Middlewares\Web` |

---

[⬅ Routage](03-routage.md) · [Index](README.md) · [Suivant : contrôleurs, requêtes, réponses ➡](05-controleurs-requetes-reponses.md)

*Réalisation : IDOHOU Moubarack A.*
