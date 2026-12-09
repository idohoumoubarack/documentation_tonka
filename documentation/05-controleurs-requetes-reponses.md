# 5. Contrôleurs, requêtes et réponses

## 5.1 Créer un contrôleur

```bash
php tonka make:controller TaskController
```

Un contrôleur applicatif étend `Clicalmani\Core\Acme\Controller` :

```php
namespace App\Http\Controllers;

use Clicalmani\Core\Acme\Controller;

class TaskController extends Controller
{
    public function index() { /* … */ }
}
```

> Le contrôleur de base fournit le pont vers le `RequestController` (`render`, `__call`). Les contrôleurs du projet de référence en héritent tous.

---

## 5.2 Injection de dépendances

L'ordre des paramètres n'a pas d'importance : chaque `InjectionLocator` remplit sa position.

### Types supportés

| Paramètre | Résolu par | Source |
|---|---|---|
| `int $id`, `string $slug` | routeur | paramètre d'URL du même nom |
| `Request` / `RequestInterface` | `InjectRequest` | requête courante (attributs, JSON, fichiers) |
| `Task $task` | `InjectResource` | route **resource** + paramètre singulier `:task` |
| service du container | container | `Clicalmani\Core\Acme\Container` |

### Exemple vérifié — route manuelle

```php
// routes/web.php
Route::get('/tasks/:id', [TaskController::class, 'show']);

// App\Http\Controllers\TaskController
public function show(int $id) : ViewInterface|ResponseInterface
{
    $task = Task::find($id) ?? abort(404);

    return Route::isApi()
        ? response()->json($task)
        : view('tasks/show', ['task' => $task]);
}
```

### Exemple vérifié — route resource (API)

```php
// routes/api.php
Route::apiResource('tasks', \App\Http\Controllers\Api\TaskController::class);

// App\Http\Controllers\Api\TaskController
public function update(RequestInterface $request, Task $task) : ResponseInterface
{
    // $request : injectée par InjectRequest
    // $task    : injectée par InjectResource (paramètre :task)
}
```

> **Vérifié** : `PATCH /api/tasks/6` met à jour la ligne 6 et renvoie le modèle sérialisé.

---

## 5.3 Valeur de retour

Le `RequestController` exige un objet réponse valide, sinon :

```php
throw new \RuntimeException('Controller action must return a valid response object.');
```

Types acceptés :

- `Clicalmani\Core\Resources\ViewInterface` (retour de `view()`) ;
- `Clicalmani\Core\Http\ResponseInterface` (`response()->…`) ;
- `Clicalmani\Core\Http\RedirectInterface` (`redirect()`).

Après l'action, le framework :

1. applique les en-têtes de `app()->response` ;
2. mesure la taille de la réponse ;
3. émet l'événement `http.request.finished` ;
4. termine par `die($response)`.

---

## 5.4 La requête (`Request`)

### Méthodes principales

| Méthode | Rôle |
|---|---|
| `all()` | tous les attributs (query + body + JSON décodé) |
| `input($name, $default)` | valeur d'un champ |
| `has($name)` / `hasAny([...])` | présence |
| `only([...])` / `except([...])` | sous-ensembles |
| `filled($name)` / `missing($name)` | remplissage |
| `header($name)` | en-tête HTTP |
| `bearerToken()` | jeton `Authorization: Bearer …` |
| `getMethod()` | verbe en minuscules |
| `route()` | route courante |
| `url()` / `fullUrl()` | URL |
| `session($key, $value?)` | session |
| `file($name)` | fichier uploadé |
| `ip()` | adresse cliente |
| `isMethod('post')` | test de verbe |
| `validate()` / `validated()` / `errors()` / `fails()` | validation (voir ch. 6) |

### Sous-classe de requête

Pour centraliser des règles :

```php
namespace App\Http\Requests;

use Clicalmani\Core\Http\Request;

class TaskRequest extends Request
{
    public function signatures() : void
    {
        $this->setSignatures([
            'title' => 'required|string|min:3|max:191',
            'body'  => 'nullable|string',
        ]);
    }

    public function authorize() : bool
    {
        return true;
    }
}
```

Le contrôleur peut alors typer `TaskRequest $request` ; `InjectRequest::validateRequest()` appelle `authorize()`, `prepareForValidation()`, `signatures()` et `messages()`.

> Constat par lecture. Le projet de référence utilise directement `Validator::make` pour garder les erreurs web et API séparées.

### Piège vérifié : `validate()` ignore ses arguments

```php
public function validate(?array $signatures = []) : array
{
    return $this->getValidator()->validated();   // $signatures n'est jamais utilisé
}
```

`$request->validate(['title' => 'required'])` ne valide donc **rien**. Il faut :

- définir `signatures()` dans une sous-classe de requête, **ou**
- utiliser `#[AsValidator([...])]` sur la méthode du contrôleur, **ou**
- appeler `Validator::make(...)` explicitement.

### JSON entrant

Pour `Content-Type: application/json`, `HttpRequest` fait :

```php
$this->attributes = array_merge(
    $this->attributes,
    json_decode($input, true) ?? $_REQUEST
);
```

Conséquences :

- un corps JSON **invalide** (par exemple octets non UTF-8) est silencieusement remplacé par `$_REQUEST` (souvent vide) ; vous recevez alors des erreurs de champs manquants ;
- aucun `JSON_THROW_ON_ERROR` ici : pas d'exception sur JSON malformé.

> Incident réel rencontré : un `curl` Windows envoyait des octets Latin-1 ; le corps était invalide en UTF-8, `json_decode` renvoyait `null`, la validation échouait. Avec un corps UTF-8 valide, tout fonctionnait.

---

## 5.5 La réponse

### Fabrique `response()`

| Méthode | Exemple | Résultat |
|---|---|---|
| `json($data)` | `response()->json($task)` | corps JSON, statut courant |
| `status($code)` | `response()->status(201)` | change le statut |
| `success($data)` | `response()->success($data)` | `{"success":true,"data":…}` |
| `error($data)` | `response()->error($msg)` | `{"success":false,"data":…}` |
| `header($name, $value)` | `response()->header('X-Foo','bar')` | ajoute un en-tête |
| `sendStatus($code)` | `response()->sendStatus(404)` | statut + corps d'erreur, **termine** |
| `redirect($uri, $code)` | `redirect('/tasks')` | redirection |
| `view($view, $data)` | `response()->view('tasks/index', …)` | rendu Twig |
| `sendFile()` / `stream()` | téléchargement | jamais de retour |
| `cookie()` / `deleteCookie()` | gestion cookies | |

### Statuts d'erreur prêts à l'emploi

`Response` utilise le trait `StatusErrors` :

```php
$response->unauthorized();   // 401
$response->forbidden();      // 403
$response->notFound();       // 404
$response->internalServerError(); // 500
```

En gateway API, `sendStatus()` renvoie un JSON :

```json
{"status_code":404,"error_code":"Not Found"}
```

### Encodage JSON

```php
private function __json(mixed $data)
{
    return json_encode(
        $data,
        JSON_PRETTY_PRINT | JSON_NUMERIC_CHECK | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        512
    );
}
```

Points d'attention :

- **sortie indentée** (`JSON_PRETTY_PRINT`) ;
- **`JSON_NUMERIC_CHECK`** : `"75001"` devient `75001` ;
- **unicode échappé** : `é` sort en `\u00e9` (les drapeaux de `config/app.php` ne sont pas utilisés ici) ;
- **`JSON_THROW_ON_ERROR`** : une donnée non encodable lève une exception.

### En-tête `Content-Type`

Dans la version 3.4.3, `sendJson()` écrivait le corps **sans envoyer d'en-tête** : les réponses JSON sortaient en `text/html`.

Correctif appliqué dans `vendor/clicalmani/foundation/src/Http/JsonResponse.php` :

```php
private function sendJson(mixed $message) : self
{
    if ( ! headers_sent() ) {
        header('Content-Type: application/json; charset=utf-8');
    }

    $this->body = new \Clicalmani\Psr\NonBufferedBody;
    // …
}
```

> **Vérifié après correctif** : `Content-Type: application/json; charset=utf-8` sur toutes les réponses API.

### Redirections

```php
return redirect('/tasks');          // 302
```

> **Vérifié** : `POST /tasks` valide avec CSRF → `302`, `Location: /tasks`.

---

## 5.6 Choisir web ou API dans un même contrôleur

Tonka n'a pas de négociation de contenu automatique. Le test explicite est :

```php
use Clicalmani\Core\Support\Facades\Route;

if (Route::isApi()) {
    return response()->json($task);
}

return view('tasks/show', ['task' => $task]);
```

> Le projet de référence sépare finalement deux contrôleurs (`TaskController` web, `Api\TaskController` API), plus lisible et conforme aux routes resource.

---

## 5.7 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `App\Http\Controllers\Controller` | `Clicalmani\Core\Acme\Controller` |
| `Request $request` | `RequestInterface` / `Request` (mêmes usages) |
| `response()->json($data, 201)` | `response()->status(201)->json($data)` |
| `return redirect()->route('tasks.index')` | `return redirect('/tasks')` (helper `route()` pour l'URL) |
| `$request->validate([...])` | **buggé** ; utiliser `Validator::make` |
| `response()->noContent()` | non observé ; utiliser `status(204)` |

---

[⬅ Middlewares](04-middlewares.md) · [Index](README.md) · [Suivant : validation ➡](06-validation.md)

*Réalisation : IDOHOU Moubarack A.*
