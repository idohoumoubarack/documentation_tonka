# 12. Le projet de référence « Tâches »

Ce chapitre décrit l'application réellement construite pour vérifier Tonka : CRUD web avec CSRF + CRUD API + JWT + clé d'API. Elle sert de banc d'essai et de preuve pour les chapitres précédents.

---

## 12.1 Arborescence utile

```text
tonka/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── TaskController.php        # web
│   │   │   └── Api/
│   │   │       └── TaskController.php    # API resource
│   │   ├── Kernel.php                    # alias 'tokenizer'
│   │   └── Middlewares/
│   │       ├── ApiKey.php
│   │       └── Tokenizer.php
│   ├── Models/
│   │   └── Task.php
│   └── Providers/
│       └── RouteServiceProvider.php      # api_prefix = 'api'
├── database/
│   ├── entities/
│   │   └── TaskEntity.php
│   └── manifests/
│       └── tasks-dump.sql
├── resources/views/
│   ├── base.twig.php
│   ├── welcome.twig.php
│   ├── 401.twig.php … 500.twig.php
│   └── tasks/
│       ├── index.twig.php
│       ├── create.twig.php
│       └── show.twig.php
├── routes/
│   ├── web.php
│   └── api.php
└── .env
```

Les fichiers `User*`, `AuthAccess*`, `Authenticator`, `PreventRouteTampering` viennent du squelette et ne sont pas utilisés par le parcours de référence.

---

## 12.2 Base de données

`.env` :

```dotenv
APP_URL = localhost:8000
DB_CONNECTION = mysql
DB_HOST = localhost
DB_PORT = 3306
DB_NAME = tonka
DB_USER = root
DB_PASSWORD = ''
DB_PROFILING_ENABLED = 0
DB_PROFILE_SLOW_QUERIES = 0
```

Création :

```bash
mysql -u root -e "CREATE DATABASE IF NOT EXISTS tonka CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mkdir -p database/manifests
php tonka migrate:entity Task
```

Table obtenue :

```sql
CREATE TABLE `tasks` (
  `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(191) NOT NULL,
  `body` TEXT NULL,
  `completed` TINYINT(3) NULL DEFAULT '0',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```

> `0` dans `.env` est une **chaîne** : sans cast, `"0"` est vrai en PHP. Voir chapitre 13.

---

## 12.3 Web

`routes/web.php` :

```php
Route::get('/', fn () => view('welcome'))->name('home');

Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
Route::get('/tasks/create', [TaskController::class, 'create'])->name('tasks.create');
Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
Route::get('/tasks/:id', [TaskController::class, 'show'])->name('tasks.show');
Route::post('/tasks/:id/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
Route::post('/tasks/:id/delete', [TaskController::class, 'destroy'])->name('tasks.destroy');
```

Contraintes du framework appliquées :

- pas de `PUT`/`DELETE` HTML sans JavaScript → `toggle` et `delete` sont des `POST` dédiés ;
- pas de method spoofing (`_method`) ;
- `:id` est contraint par `Route::pattern('id', '[0-9]+')` ;
- chaque formulaire POST contient `@csrf`.

Contrôleur (extraits) :

```php
public function index() : ViewInterface|ResponseInterface
{
    $tasks = (new Task)->get();
    return view('tasks/index', ['tasks' => $tasks]);
}

public function store(RequestInterface $request) : RedirectInterface|ResponseInterface
{
    $validator = Validator::make([
        'title' => 'required|string|min:3|max:191',
        'body'  => 'nullable|string',
    ], $request->all(), Validator::ERROR_SILENCE);

    if ($validator->fails()) return redirect('/tasks/create');

    Task::create([
        'title'     => $validator->validated()['title'],
        'body'      => $validator->validated()['body'] ?? null,
        'completed' => false,
    ]);

    return redirect('/tasks');
}

public function show(int $id) : ViewInterface|ResponseInterface
{
    $task = Task::find($id) ?? abort(404);
    return view('tasks/show', ['task' => $task]);
}
```

---

## 12.4 API

`routes/api.php` :

```php
Route::apiResource('tasks', \App\Http\Controllers\Api\TaskController::class);

Route::get('/ping', fn () => response()->json(['pong' => true]))
    ->middleware(\App\Http\Middlewares\ApiKey::class);

Route::get('/token', fn () => response()->json([
    'token' => (new \Clicalmani\Core\Auth\AuthServiceProvider())->generateToken(),
]));

Route::group(function () {
    Route::get('/me', fn () => response()->json(['ok' => true]));
})->middleware('tokenizer');
```

`Api\TaskController` utilise la liaison implicite :

```php
public function show(Task $task) : ResponseInterface
{
    return response()->json($task);
}
```

---

## 12.5 Lancer

```bash
# 1. dépendances
composer install

# 2. clé
php tonka key:generate

# 3. base
mysql -u root -e "CREATE DATABASE IF NOT EXISTS tonka CHARACTER SET utf8mb4;"
php tonka migrate:entity Task

# 4. serveur
php -S localhost:8000 server.php
# ou
php tonka dev
```

Ouvrir `http://localhost:8000/tasks`.

---

## 12.6 Matrice de tests vérifiée

### Web

| Test | Attendu | Observé |
|---|---|---|
| `GET /` | 200 | 200 |
| `GET /tasks` | 200, liste | 200 |
| `GET /tasks/create` | 200, formulaire avec jeton | 200 |
| `POST /tasks` sans `csrf_token` | 403 | 403 |
| `POST /tasks` avec jeton, titre valide | 302 → `/tasks` | 302 |
| `POST /tasks` avec jeton, titre `ab` | redirection create | 302 |
| `GET /tasks/1` | 200 | 200 |
| `GET /tasks/999` | 404 | 404 |
| `POST /tasks/1/toggle` | 302, état inversé | 302 + DB modifiée |
| `POST /tasks/1/delete` | 302, ligne supprimée | 302 + DB modifiée |
| routes nommées `route('tasks.index')`, `route('tasks.show', 1)` | `/tasks`, `/tasks/1` | conforme |

### API

| Test | Attendu | Observé |
|---|---|---|
| `GET /api/tasks` | 200 tableau | 200 |
| `POST /api/tasks` valide | 201 | 201 |
| `POST /api/tasks` `{"title":"ab"}` | 422 | 422 |
| `GET /api/tasks/999` | 404 JSON | 404 |
| `PATCH /api/tasks/1` | 200 | 200 |
| `DELETE /api/tasks/1` | 200 `{"deleted":true}` | 200 |
| `GET /api/ping` sans clé | 401 | 401 |
| `GET /api/ping` avec `X-Api-Key` | 200 | 200 |
| `GET /api/me` sans JWT | 401 | 401 |
| `GET /api/me` avec JWT | 200 | 200 |
| `POST` avec titre accentué UTF-8 | 201 | 201 |

### CLI

| Test | Observé |
|---|---|
| `php tonka list` | liste complète |
| `php tonka migrate:entity Task --dump tasks-dump` | fichier SQL généré |
| `php tonka key:generate` | `APP_KEY` mise à jour |

---

## 12.7 Reproduire les tests rapidement

Un script Bash peut enchaîner :

```bash
BASE=http://localhost:8000

# API : créer
curl -s -o /dev/null -w '%{http_code}\n' -X POST $BASE/api/tasks \
  -H 'Content-Type: application/json' \
  --data-binary '{"title":"Test"}'

# API : 404
curl -s -o /dev/null -w '%{http_code}\n' $BASE/api/tasks/999999

# API : clé
curl -s -o /dev/null -w '%{http_code}\n' $BASE/api/ping
curl -s -o /dev/null -w '%{http_code}\n' $BASE/api/ping -H 'X-Api-Key: secret'

# Web : CSRF
curl -s -o /dev/null -w '%{http_code}\n' -X POST $BASE/tasks -d 'title=abc'
```

Pour le POST web avec jeton, récupérez d'abord le cookie et le champ :

```bash
curl -s -c cookies.txt $BASE/tasks/create > form.html
TOKEN=$(grep -o "name='csrf_token' value='[^']*'" form.html | sed "s/.*value='//;s/'//")
curl -i -b cookies.txt -X POST $BASE/tasks --data-urlencode "csrf_token=$TOKEN" --data-urlencode "title=Ma tâche"
```

---

## 12.8 Notes de maintenance

- les correctifs `vendor/` (validation, JSON, injection) sont **perdus** à chaque `composer update` ;
- `/api/token` est une route de démonstration à supprimer ;
- `APP_KEY` actuelle est un hash bcrypt : utilisable comme secret HMAC, mais régénérez-la pour un vrai déploiement ;
- pas de tests automatisés fournis : la matrice ci-dessus est la référence.

---

[⬅ CLI](11-console-cli.md) · [Index](README.md) · [Suivant : défauts et correctifs ➡](13-defauts-constates-et-correctifs.md)

*Réalisation : IDOHOU Moubarack A.*
