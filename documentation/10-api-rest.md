# 10. API REST

Tonka distingue deux « gateways » : `web` et `api`. L'API se reconnaît à son **préfixe**, pas à un `Accept: application/json`.

---

## 10.1 Activation

`App\Providers\RouteServiceProvider` :

```php
protected string $api_prefix = 'api';
```

Dans `register()` :

```php
if (Route::isApi()) {
    Route::group(fn() => require_once root_path($this->api_handler))
        ->prefix($this->api_prefix)
        ->middleware('api');
} else {
    Route::group(fn() => require_once root_path($this->web_handler))
        ->middleware('web');
}
```

- `Route::isApi()` teste `preg_match("/^\/api/", client_url())` ;
- les routes de `routes/api.php` sont donc toutes servies sous `/api` ;
- le groupe `api` n'a **pas** de CSRF (contrairement à `web`).

> Conséquence : une requête vers `/api/...` est traitée comme API même sans en-tête `Accept`. Inversement, `/tasks` reste web même avec `Accept: application/json`.

---

## 10.2 Routes resource

```php
Route::apiResource('tasks', \App\Http\Controllers\Api\TaskController::class);
```

Génère :

| Verbe | URI | Action | Paramètre |
|---|---|---|---|
| GET | `/api/tasks` | `index` | — |
| POST | `/api/tasks` | `store` | — |
| GET | `/api/tasks/:task` | `show` | `:task` |
| PUT/PATCH | `/api/tasks/:task` | `update` | `:task` |
| DELETE | `/api/tasks/:task` | `destroy` | `:task` |

Le paramètre est le **singulier** du nom (`tasks` → `:task`). C'est la condition pour la liaison implicite : `Task $task` est résolu par `InjectResource`.

`Route::resource('tasks', …)` (sans `api`) ajoute `create` et `edit`.

---

## 10.3 Contrôleur API

```php
namespace App\Http\Controllers\Api;

use App\Models\Task;
use Clicalmani\Core\Acme\Controller;
use Clicalmani\Core\Http\RequestInterface;
use Clicalmani\Core\Http\ResponseInterface;
use Clicalmani\Validation\Validator;

class TaskController extends Controller
{
    public function index() : ResponseInterface
    {
        return response()->json((new Task)->get()->toArray());
    }

    public function store(RequestInterface $request) : ResponseInterface
    {
        $validator = Validator::make([
            'title' => 'required|string|min:3|max:191',
            'body'  => 'nullable|string',
        ], $request->all(), Validator::ERROR_SILENCE);

        if ($validator->fails()) {
            return response()->status(422)->json(['errors' => $validator->errors()]);
        }

        $validated = $validator->validated();

        $task = Task::create([
            'title'     => $validated['title'],
            'body'      => $validated['body'] ?? null,
            'completed' => false,
        ]);

        return response()->status(201)->json($task);
    }

    public function show(Task $task) : ResponseInterface
    {
        return response()->json($task);
    }

    public function update(RequestInterface $request, Task $task) : ResponseInterface
    {
        $values = [];

        if ($request->has('title')) {
            $validator = Validator::make([
                'title' => 'required|string|min:3|max:191',
            ], $request->all(), Validator::ERROR_SILENCE);

            if ($validator->fails()) {
                return response()->status(422)->json(['errors' => $validator->errors()]);
            }

            $values['title'] = $validator->validated()['title'];
        }

        if ($request->has('body')) $values['body'] = $request->input('body');

        if ($request->has('completed')) {
            $values['completed'] = filter_var($request->input('completed'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($values) $task->update($values);

        return response()->json($task);
    }

    public function destroy(Task $task) : ResponseInterface
    {
        $task->delete();
        return response()->json(['deleted' => true]);
    }
}
```

---

## 10.4 Codes et corps — matrice vérifiée

| Requête | Statut | Corps |
|---|---|---|
| `GET /api/tasks` | 200 | tableau JSON |
| `GET /api/tasks/1` | 200 | objet tâche |
| `GET /api/tasks/999` | 404 | `{"status_code":404,"error_code":"Not Found"}` |
| `POST /api/tasks` valide | 201 | tâche créée |
| `POST /api/tasks` titre court | 422 | `{"errors":{"title":"The string must be at least 3 characters long."}}` |
| `POST /api/tasks` sans titre | 422 | erreur `required` |
| `PATCH /api/tasks/1` | 200 | tâche mise à jour |
| `DELETE /api/tasks/1` | 200 | `{"deleted":true}` |
| `GET /api/ping` sans `X-Api-Key` | 401 | `{"error":"Invalid API key"}` |
| `GET /api/ping` avec clé | 200 | `{"pong":true}` |
| `GET /api/me` sans jeton | 401 | JSON d'erreur |
| `GET /api/me` avec JWT | 200 | `{"ok":true}` |

En-têtes observés après correctif :

```http
HTTP/1.1 201 Created
Content-Type: application/json; charset=utf-8
Access-Control-Allow-Origin: *
Access-Control-Allow-Credentials:
Access-Control-Max-Age: 86400
```

---

## 10.5 Exemples `curl`

### Créer (UTF-8)

Sous Windows/Git Bash, évitez `-d '{...}'` avec des accents : le shell peut envoyer des octets non UTF-8. Écrivez un fichier puis :

```bash
python -c "import json;open('body.json','w',encoding='utf-8').write(json.dumps({'title':'Acheter du pain','body':'Baguette'},ensure_ascii=False))"

curl -i -X POST http://localhost:8000/api/tasks \
  -H 'Content-Type: application/json' \
  --data-binary @body.json
```

### Lister / lire

```bash
curl -s http://localhost:8000/api/tasks
curl -s http://localhost:8000/api/tasks/1
```

### Mettre à jour

```bash
curl -i -X PATCH http://localhost:8000/api/tasks/1 \
  -H 'Content-Type: application/json' \
  -d '{"completed":true}'
```

### Supprimer

```bash
curl -i -X DELETE http://localhost:8000/api/tasks/1
```

### Clé d'API

```bash
curl -i http://localhost:8000/api/ping -H 'X-Api-Key: secret'
```

### Jeton

```bash
TOKEN=$(curl -s http://localhost:8000/api/token | python -c "import sys,json;print(json.load(sys.stdin)['token'])")
curl -i http://localhost:8000/api/me -H "Authorization: Bearer $TOKEN"
```

> N'extrayez pas le jeton avec `sed`/`grep` : le JSON est indenté et vous risquez de récupérer `"Bearer {"`.

---

## 10.6 Middleware `ApiKey`

```php
class ApiKey extends Middleware
{
    public function handle(RequestInterface $request, ResponseInterface $response, \Closure $next)
    {
        if ($request->header('X-Api-Key') === env('API_KEY', 'secret')) {
            return $next();
        }

        return response()->status(401)->json(['error' => 'Invalid API key']);
    }
}
```

Usage ponctuel :

```php
Route::get('/ping', fn () => response()->json(['pong' => true]))
    ->middleware(ApiKey::class);
```

> **Vérifié** : 401 sans clé, 200 avec. Un middleware passé en **classe** à une route est résolu directement ; un alias (`'api.key'`) doit être déclaré dans `App\Http\Kernel` et être une sous-classe de `Middleware`.

---

## 10.7 CORS

`config/cors.php` :

```php
'allowed_origin'      => '*',
'allowed_methods'     => ['GET','POST','PUT','PATCH','DELETE','OPTIONS'],
'allowed_headers'     => $_SERVER['HTTP_ACCESS_CONTROL_REQUEST_HEADERS'] ?? '*',
'max_age'             => 86400,
'allow_credentials'   => false,
```

`RouteServiceProvider::setHeaders()` applique ces en-têtes à **toutes** les requêtes, web comprises, et termine immédiatement les `OPTIONS` par un `204`.

Deux remarques :

- `allowed_origin: '*'` combiné à des cookies est interdit par les navigateurs ; pour du credentialed CORS, mettez une origine précise ;
- `allow_credentials => false` produit tout de même l'en-tête `Access-Control-Allow-Credentials:` **vide** (le test est `isset`, pas une vérification de vérité). Sans conséquence pratique, mais à corriger pour un en-tête propre.

---

## 10.8 Format JSON

Rappel du chapitre 5 :

- `JSON_PRETTY_PRINT` : réponses indentées ;
- `JSON_NUMERIC_CHECK` : `"42"` → `42` ;
- `JSON_UNESCAPED_SLASHES` ;
- `JSON_THROW_ON_ERROR` ;
- **pas** d'échappement Unicode désactivé : `é` → `\u00e9` ;
- `Content-Type` corrigé localement (sinon `text/html`).

Les drapeaux `config/app.php` (`json` / `json_options`) ne sont **pas** lus par `JsonResponse`. Pour changer le format, modifiez `__json()` ou le correctif.

---

## 10.9 Pagination

`Task::paginate(15)` existe côté ORM, mais aucune enveloppe JSON standard (`data`, `meta`, `links`) n'est fournie. Sérialisez le résultat vous-même :

```php
return response()->json([
    'data' => $page->toArray(),
    'total' => Task::count(),
]);
```

> Constat par lecture ; non exercé dans le projet de référence.

---

## 10.10 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `routes/api.php` + prefix auto | identique (`api_prefix`) |
| `Route::apiResource` | identique, paramètre singulier |
| `$request->validate` | `Validator::make` |
| `response()->json($data, 201)` | `status(201)->json($data)` |
| `middleware('auth:api')` | middleware JWT maison |
| `config/cors.php` | identique |
| `php artisan route:list` | **absent** |

---

[⬅ JWT](09-authentification-jwt.md) · [Index](README.md) · [Suivant : console CLI ➡](11-console-cli.md)

*Réalisation : IDOHOU Moubarack A.*
