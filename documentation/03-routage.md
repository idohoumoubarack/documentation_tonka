# 3. Routage

## 3.1 Où déclarer les routes

| Fichier | Chargé quand | Préfixe |
|---|---|---|
| `routes/web.php` | toute requête hors préfixe API | aucun |
| `routes/api.php` | `Route::isApi()` est vrai (URL commençant par `api`) | `api` |

`App\Providers\RouteServiceProvider` pilote ce choix :

```php
class RouteServiceProvider extends ServiceProvider
{
    protected string $api_prefix = 'api';
    protected string $parameter_prefix = ':';

    public function register() : void
    {
        $this->routes(function () {
            if (Route::isApi()) {
                Route::group(fn () => require_once root_path($this->api_handler))
                    ->prefix($this->api_prefix)
                    ->middleware('api');
            } elseif (Route::isBroadcasting()) {
                // canaux + broadcasting
            } else {
                Route::group(fn () => require_once root_path($this->web_handler))
                    ->middleware('web');
            }
        });
    }

    public function boot(?Container $container = null): void
    {
        Route::pattern('id', '[0-9]+');
    }
}
```

> **Vérifié** : `GET /api/tasks` est bien servi par `routes/api.php` avec le préfixe `/api` ; `GET /tasks` par `routes/web.php`.

### Comment `isApi()` décide

```php
// vendor/clicalmani/routing/src/Router.php
public function isApi() : bool
{
    if (isConsoleMode() && defined('CONSOLE_API_ROUTE')) return true;

    $api = Config::route('api_prefix');

    return preg_match("/^\/$api/", client_url()) === 1;
}

public function gateway() : string
{
    return $this->isApi() ? 'api' : 'web';
}
```

Le préfixe provient de `App\Providers\RouteServiceProvider::$api_prefix`. Changer cette propriété change à la fois l'URL et le gateway logique.

---

## 3.2 Routes de base

```php
use Clicalmani\Core\Support\Facades\Route;

Route::get('/', fn () => view('welcome'))->name('home');

Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
```

### Verbes disponibles

`get`, `post`, `put`, `patch`, `delete`, `options` (le routeur enregistre aussi `options` pour CORS).

### Paramètres d'URL

Le préfixe de paramètre est `:` (configurable via `$parameter_prefix`).

```php
Route::get('/tasks/:id', [TaskController::class, 'show']);
```

Le contrôleur reçoit la valeur par **nom** :

```php
public function show(int $id) { /* $id vaut le segment */ }
```

### Contraintes

```php
// Dans le boot du provider : contrainte globale
Route::pattern('id', '[0-9]+');
```

> Constat par lecture : la contrainte globale est appliquée aux segments portant le même nom. Une contrainte locale (`->where(...)`) existe dans l'API du routeur, mais n'a pas été testée dans ce projet.

---

## 3.3 Routes nommées

```php
Route::get('/tasks', ...)->name('tasks.index');
Route::get('/tasks/:id', ...)->name('tasks.show');
```

Résolution avec le helper `route()` :

```php
route('tasks.index');                 // "/tasks"
route('tasks.show', ['id' => 1]);     // "/tasks/1"
```

> **Vérifié à l'exécution** : les deux appels renvoient exactement ces chaînes.

---

## 3.4 Groupes

```php
Route::group(function () {
    Route::get('/me', fn () => response()->json(['ok' => true]));
})->middleware('tokenizer');
```

Options de groupe observées dans le code :

- `prefix(string $prefix)` ;
- `middleware(string|array $middleware)` ;
- `controller(string $class)` ;
- `where(string $param, string $rule)` (via le constructeur de groupe).

### Groupe et préfixe API

```php
Route::group(fn () => require_once root_path($this->api_handler))
    ->prefix('api')
    ->middleware('api');
```

Détail d'implémentation : lorsque `prefix()` reçoit exactement la valeur de `api_prefix`, le groupe récupère les routes par verbe via `Registry::getRoutesByVerb()`. C'est ce qui rattache les routes déclarées dans un groupe imbriqué au préfixe `/api`.

> Constat par lecture ; le résultat est vérifié par les URLs `/api/...` fonctionnelles.

---

## 3.5 Routes resource

Tonka génère des routes REST et marque la route comme « resourceful », ce qui active la **liaison implicite de modèle**.

```php
Route::resource('tasks', TaskController::class);      // web : index, create, store, show, edit, update, destroy
Route::apiResource('tasks', TaskController::class);   // api : index, store, show, update, destroy
Route::singleton('profile', ProfileController::class);
Route::apiSingleton('profile', ProfileController::class);
```

### Nommage des paramètres

Le paramètre est le **singulier** de la ressource :

```text
Route::apiResource('tasks', …)  →  /tasks/:task
```

> **Vérifié** : `GET /api/tasks/1` alimente `function show(Task $task)` via `InjectResource`. Le modèle est chargé par la clé primaire.

### Liaison implicite : conditions

1. la route doit être créée par `resource` / `apiResource` (sinon `InjectResource` lève une exception) ;
2. le paramètre du contrôleur doit être typé avec le modèle (`Task $task`) ;
3. le paramètre d'URL doit correspondre au nom singulier (`:task`).

En cas d'identifiant absent, le contrôleur reçoit un `404` **après le correctif du chapitre 13**. Sans ce correctif, une `TypeError` 500 est levée.

### Options magiques des resources

`Resource` expose des méthodes qui configurent les routes générées :

| Méthode | Effet |
|---|---|
| `missing(callable)` | callback exécuté quand `show`/`edit`/`create` ne trouve pas la ressource |
| `distinct(bool)` | restreint `index` aux résultats distincts |
| `ignore(bool)` | ignore l'avertissement de clé sur `store`/`update` |
| `from(string $table)` | table source de `destroy` |
| `calcRows(bool)` | `SQL_CALC_FOUND_ROWS` sur `index` |
| `limit(int $offset, int $count)` | pagination SQL sur `index` |
| `orderBy(string $order)` | tri SQL sur `index` |

> Constat par lecture. Ces options n'ont pas toutes été exercées ; seules la génération des routes et la liaison implicite ont été vérifiées.

### Pas de *method spoofing*

Contrairement à Laravel, aucune prise en charge de `_method` n'a été trouvée.

Conséquence : un formulaire HTML ne peut pas envoyer `DELETE /tasks/:task`. Dans le projet de référence, la suppression web passe par :

```php
Route::post('/tasks/:id/delete', [TaskController::class, 'destroy'])->name('tasks.destroy');
```

En API, `DELETE /api/tasks/:task` fonctionne normalement (testé avec `curl -X DELETE`).

---

## 3.6 Le piège du « gate » `Route::middleware('alias')`

Le squelette d'origine contenait :

```php
Route::middleware('tokenizer');      // ← ne protège PAS les routes suivantes
Route::get('/me', ...);
```

**Comportement réel (vérifié)** : `Router::middleware($name)` :

1. résout le middleware ;
2. démarre un enregistrement ;
3. appelle `boot()` du middleware ;
4. applique le middleware aux routes enregistrées **pendant ce boot** ;
5. s'arrête.

Les routes déclarées **après** l'appel ne sont donc pas protégées. `GET /api/me` renvoyait `200` sans jeton.

Deux usages corrects :

```php
// A. Groupe explicite (utilisé dans le projet)
Route::group(function () {
    Route::get('/me', ...);
})->middleware('tokenizer');

// B. Convention du squelette : le middleware inclut son propre fichier de routes
class Tokenizer extends Middleware
{
    public function boot() : void
    {
        $this->include('auth'); // charge routes/auth.php pendant l'enregistrement
    }
}
```

Voir chapitre 4 pour la résolution des alias.

---

## 3.7 Route introuvable et 404 applicatif

- URL inconnue → le routeur ne trouve aucune route ; le `RequestController` applique sa logique de route manquante.
- Ressource absente sur une route resource → `ModelNotFoundException` → handler 404 (après correctif).
- Ressource absente sur une route manuelle → code applicatif : `Task::find($id) ?? abort(404)`.

> **Vérifié** : `/tasks/999` → `404` ; `/api/tasks/999` → `404` avec corps JSON `{"status_code":404,"error_code":"Not Found"}`.

---

## 3.8 Correspondance Laravel

| Laravel | Tonka | Différence notable |
|---|---|---|
| `Route::get('/x/{id}')` | `Route::get('/x/:id')` | préfixe `:` |
| `Route::resource()` | `Route::resource()` | paramètre au singulier |
| `Route::apiResource()` | `Route::apiResource()` | idem |
| `->whereNumber('id')` | `Route::pattern('id', '[0-9]+')` | contraintes globales |
| `route('name', [...])` | `route('name', [...])` | identique |
| `Route::middleware(...)->group(...)` | `Route::group(...)->middleware(...)` | ordre inversé |
| `_method` spoofing | absent | utiliser POST personnalisé |

---

[⬅ Structure et cycle de vie](02-structure-et-cycle-de-vie.md) · [Index](README.md) · [Suivant : middlewares ➡](04-middlewares.md)

*Réalisation : IDOHOU Moubarack A.*
