# 2. Structure du projet et cycle de vie d'une requête

## 2.1 Arborescence du squelette

```text
tonka/
├── app/
│   ├── Http/
│   │   ├── Controllers/        # contrôleurs web et API
│   │   ├── Middlewares/        # middlewares applicatifs
│   │   └── Kernel.php          # piles web/api + règles personnalisées
│   ├── Listeners/              # écouteurs d'événements
│   ├── Models/                 # modèles ORM
│   └── Providers/              # fournisseurs applicatifs
├── bootstrap/
│   └── app.php                 # point d'entrée du bootstrap
├── config/                     # configuration (voir ch. 1)
├── database/
│   ├── entities/               # entités (schéma)
│   ├── factories/              # fabriques de données
│   ├── seeders/                # seeders
│   └── manifests/              # dumps SQL générés
├── public/
│   └── index.php               # front controller HTTP
├── resources/
│   └── views/                  # templates Twig (.twig.php)
├── routes/
│   ├── web.php
│   └── api.php
├── storage/                    # logs, sessions, cache
├── test/                       # contrôleurs de test
├── tonka                       # exécutable CLI
└── server.php                  # routeur du serveur PHP intégré
```

---

## 2.2 Le point d'entrée HTTP

`public/index.php` :

```php
require_once $_SERVER['DOCUMENT_ROOT'] . '/vendor/autoload.php';

(require_once dirname(__DIR__) . '/bootstrap/app.php')->handleRequest();
```

`bootstrap/app.php` :

```php
return \Clicalmani\Core\Maker\Application::setup(rootPath: dirname(__DIR__))
            ->withMailer()
            ->withEvents()
            ->run();
```

### Ce que fait `run()`

1. charge la configuration (`app.php`, `database.php`, etc.) ;
2. applique l'environnement et les erreurs ;
3. boote le noyau HTTP ;
4. enregistre les `providers` de `config/app.php` ;
5. délègue au `RequestController`.

> Vérifié : une exception dans un provider ou un middleware interrompt la requête avant tout rendu.

---

## 2.3 Boot du noyau HTTP

`App\Http\Kernel` étend `Clicalmani\Core\Maker\HttpKernel`.

### Deux tableaux

```php
protected array $middleware = [
    'web' => [ /* middlewares web */ ],
    'api' => [ /* middlewares api */ ],
];

protected array $custom_rules = [
    /* règles de validation personnalisées */
];
```

### Ce qu'en fait `HttpKernel::boot()` / `register()`

`boot()` construit :

```php
'web' => array_merge(
    ['web' => \Clicalmani\Core\Http\Middlewares\Web::class],
    array_merge($this->middleware['web'], Web::getGlobals())
),
'api' => array_merge(
    ['api' => \Clicalmani\Core\Http\Middlewares\Api::class],
    array_merge($this->middleware['api'], Api::getGlobals())
),
```

`register()` écrit le résultat dans `config('http')` :

```php
$http_config['web'] = $this->middleware['web'];
$http_config['api'] = $this->middleware['api'];
$http_config['custom_rules'] = $this->custom_rules;
```

> **Vérifié à l'exécution** : après boot, `config('http')` contient bien
> `['api' => ['api' => Api::class, 'tokenizer' => App\Http\Middlewares\Tokenizer::class, 0 => 'api'], …]`.
>
> **Mais** l'exécution globale des middlewares ne lit pas `config('http')` : elle lit les listes statiques `Web::getGlobals()` / `Api::getGlobals()`. Conséquence détaillée au chapitre 4 : déclarer un middleware dans `Kernel::$middleware['api']` ne le rend pas global ; cela enregistre seulement un **alias résolvable**.

---

## 2.4 La chaîne `RequestController`

Pour une requête HTTP, `handleRequest()` appelle le pipeline suivant (fichier `vendor/clicalmani/foundation/src/Http/Controllers/RequestController.php`) :

```text
URL
 │
 ├─▶ résolution de la route (Router / Registry)
 │
 ├─▶ création de la Request (HttpRequest)
 │
 ├─▶ isAuthorized() : middlewares de route, puis globaux
 │       └─ arrêt au premier statut ≠ 200
 │
 ├─▶ injection de dépendances (InjectionLocator)
 │       ├─ InjectRequest  → Request / RequestInterface
 │       └─ InjectResource → modèle lié à une route resource
 │
 ├─▶ appel de la méthode du contrôleur
 │
 ├─▶ conversion du retour en réponse
 │       ├─ ViewInterface     → rendu Twig
 │       ├─ ResponseInterface → statut + corps
 │       └─ RedirectInterface → statut + Location
 │
 ├─▶ hook « after »
 ├─▶ terminate / événement http.request.finished
 └─▶ die($response)
```

### Injection de dépendances

- Les paramètres **scalaires** sont résolus par **nom** depuis les paramètres de route : une route `/tasks/:id` alimente `function show(int $id)`.
- `RequestInterface` (ou une sous-classe de `Request`) est injecté par `InjectRequest`.
- Un paramètre typé **modèle** est injecté par `InjectResource` **uniquement pour une route resource** (`Route::resource` / `Route::apiResource`).

### Ordre des middlewares

```php
// vendor/clicalmani/routing/src/Route.php
public function getMiddlewares() : array
{
    $globals = Route::isApi()
        ? Api::getGlobals()
        : Web::getGlobals();

    return array_unique(
        array_diff(array_merge($this->middlewares, $globals), $this->excluded_middlewares)
    );
}
```

Les middlewares **déclarés sur la route** passent avant les globaux. Le premier middleware qui renvoie un statut ≠ 200 arrête la pile (`HandlesMiddleware::checkMiddlewares()`), et ce statut devient la réponse.

> **Vérifié** : `GET /api/me` sans jeton renvoie `401` et n'atteint jamais la closure ; avec un jeton valide, il renvoie `200`.

---

## 2.5 Cycle CLI

`tonka` (racine) :

```php
require __DIR__ . '/vendor/autoload.php';

(require_once __DIR__ . '/bootstrap/app.php')
    ->handleCommands();
```

`handleCommands()` construit une application Symfony Console et expose les commandes du paquet `clicalmani/console`. Voir chapitre 11.

---

## 2.6 Défauts d'architecture constatés

### 2.6.1 `catch` mort dans le boot

`vendor/clicalmani/foundation/src/Maker/Application.php` (~ligne 431) :

```php
} catch (\Throwable $e) { throw $e;
    if ( ! $this->environment('production') ) {
        (new \Clicalmani\Core\Resources\ErrorRenderer)->render($e);
    }
}
```

Le `throw $e;` rend le rendu d'erreur **inatteignable** : en développement, l'utilisateur voit la page d'erreur brute de PHP.

### 2.6.2 Même schéma dans `RequestController`

```php
} catch (\Throwable $e) { throw $e;
    $request->status = 500;
    ...
}
```

Idem : le renderer applicatif n'est jamais appelé.

> Ces deux points expliquent pourquoi les erreurs apparaissent sous forme de `Fatal error` HTML au lieu d'une page 500 soignée.

### 2.6.3 Statut HTTP réel masqué par le serveur intégré

Avec `php -S`, lorsqu'un `Fatal error` survient **après** l'envoi des en-têtes, le client reçoit `HTTP/1.1 200 OK` avec le message d'erreur dans le corps. Ne vous fiez donc pas au seul code HTTP pour détecter une erreur pendant le développement : inspectez le corps, ou utilisez un vrai serveur web.

> Vérifié : `GET /api/tasks/999` renvoyait `200` + `Fatal error` avant correctif, puis `404` après.

---

## 2.7 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `public/index.php` → `bootstrap/app.php` | identique dans l'esprit |
| `Illuminate\Foundation\Http\Kernel` | `App\Http\Kernel` étendant `Clicalmani\Core\Maker\HttpKernel` |
| `bootstrap/app.php` fluent API | `Application::setup()->withMailer()->withEvents()->run()` |
| Middleware globaux du Kernel | Registre d'alias + piles statiques (voir ch. 4) |
| Container PSR-11 | `Clicalmani\Core\Acme\Container` |

---

[⬅ Installation et configuration](01-installation-et-configuration.md) · [Index](README.md) · [Suivant : routage ➡](03-routage.md)

*Réalisation : IDOHOU Moubarack A.*
