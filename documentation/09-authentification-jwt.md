# 9. Authentification JWT

Tonka fournit un JWT minimal dans `Clicalmani\Core\Auth\AuthServiceProvider`. Il n'y a **ni guard, ni provider, ni login intégré** : le framework signe et vérifie des jetons, à vous de gérer les utilisateurs.

---

## 9.1 Configuration

`config/auth.php` :

```php
return [
    'tokens' => [
        'header' => [
            'algo' => 'HS256',
            'type' => 'JWT',
        ],
        'expire' => 86400,   // secondes
        'algo'   => 'sha256', // algorithme hash_hmac
    ],
];
```

Le secret est **`$_ENV['APP_KEY']`**, pas une clé dédiée :

```php
if (empty($_ENV['APP_KEY'])) {
    throw new \RuntimeException('APP_KEY environment variable is not set.');
}
$this->secret = $_ENV['APP_KEY'];
```

Générez-la avec :

```bash
php tonka key:generate
```

> `APP_KEY` doit être long et aléatoire : il signe aussi les sessions.

---

## 9.2 Générer un jeton

```php
use Clicalmani\Core\Auth\AuthServiceProvider;

$token = (new AuthServiceProvider())->generateToken();
```

Le payload par défaut :

```json
{
  "iss": "http://localhost:8000",
  "iat": 1780000000,
  "jti": null,
  "exp": 1780086400
}
```

En-tête :

```json
{"alg":"HS256","typ":"JWT"}
```

Signature :

```php
hash_hmac('sha256', "$headers.$payload", $secret, true)
```

puis base64url sans `=`.

### Personnaliser

```php
$jwt = new AuthServiceProvider(jti: 'session-42');
$jwt->setExpiration(3600);
$token = $jwt->generateToken();
```

| Méthode | Effet |
|---|---|
| `__construct($jti)` | claim `jti` |
| `setJti($jti)` | remplace `jti` |
| `setExpiration($seconds)` | durée de vie |
| `generateToken()` | chaîne `header.payload.signature` |
| `verifyToken($token)` | payload (`stdClass`) ou `false` |

---

## 9.3 Vérifier un jeton

`verifyToken()` :

1. refuse un jeton vide ou sans 3 segments ;
2. recalcule la signature et compare avec `hash_equals` ;
3. décode le payload ;
4. refuse si `exp <= time()`.

Retour : l'objet payload, ou `false`.

```php
$payload = (new AuthServiceProvider())->verifyToken($token);

if (false === $payload) {
    return response()->unauthorized();
}
```

### Middleware dédié (vérifié)

```php
namespace App\Http\Middlewares;

use Clicalmani\Core\Auth\AuthServiceProvider;
use Clicalmani\Core\Http\Middlewares\Middleware;
use Clicalmani\Core\Http\RedirectInterface;
use Clicalmani\Core\Http\RequestInterface;
use Clicalmani\Core\Http\ResponseInterface;

class Tokenizer extends Middleware
{
    public function handle(RequestInterface $request, ResponseInterface $response, \Closure $next) : ResponseInterface|RedirectInterface
    {
        $payload = (new AuthServiceProvider())->verifyToken($request->bearerToken());

        if (false !== $payload) return $next();

        return $response->unauthorized();
    }
}
```

Enregistrement dans `App\Http\Kernel` (registre d'alias) :

```php
protected $middleware = [
    'web' => [...],
    'api' => [
        'tokenizer' => \App\Http\Middlewares\Tokenizer::class,
    ],
];
```

Application à un groupe :

```php
Route::group(function () {
    Route::get('/me', fn () => response()->json(['ok' => true]));
})->middleware('tokenizer');
```

> **Piège vérifié** : `Route::middleware('tokenizer')` appelé seul n'affecte **que** les routes enregistrées pendant le `boot()` du middleware. Pour protéger un ensemble de routes, utiliser `Route::group(...)->middleware(...)`.
>
> **Autre piège** : le middleware doit étendre `Clicalmani\Core\Http\Middlewares\Middleware`. Le squelette fourni (`Tokenizer extends JWTAuth`) ne passe pas `MiddlewareAccessor::exists()` et lève `Unknow middleware tokenizer specified`.

---

## 9.4 Preuves d'exécution

```text
GET /api/token
→ 200 {"token":"eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9…"}

GET /api/me                         (sans Authorization)
→ 401

GET /api/me                         (Authorization: Bearer <jeton valide>)
→ 200 {"ok":true}

GET /api/me                         (jeton falsifié)
→ 401
```

> La route `/api/token` du projet de référence est une **démonstration** : à supprimer en production.

---

## 9.5 Limites et points de sécurité

| Point | Détail |
|---|---|
| Pas de rafraîchissement | aucun refresh token ; régénérez avant `exp` |
| Pas de révocation | pas de liste noire ; un jeton volé reste valide jusqu'à expiration |
| `jti` libre | non vérifié, utile seulement pour tracer |
| En-tête non vérifié | `alg` n'est pas relu ; seule la signature HMAC compte (pas de faille `alg:none`, car l'algo est fixé côté serveur) |
| Padding base64 | `str_pad(..., strlen($parts[1]) % 4, '=', STR_PAD_RIGHT)` est incorrect : la longueur de padding doit être `(4 - len % 4) % 4`. Quand `len % 4 === 1` ou `3`, le décodage échoue et le jeton est refusé à tort |
| Secret partagé | `APP_KEY` sert au JWT **et** aux sessions ; une rotation invalide tous les jetons |
| Aucun utilisateur | le payload ne contient pas d'identité ; ajoutez `sub` via `jti` ou étendez le provider |

> Le point padding est un **constat par lecture** : le jeton de test est passé, car sa longueur tombait sur un cas favorable. À corriger si vous produisez des jetons de longueurs variées.

---

## 9.6 Sessions (web)

Le web n'utilise pas JWT : la session PHP est démarrée par le middleware `Web` et exposée par :

```php
$request->session('user:id')->get();
session('errors');
```

`Authenticate` (dans `foundation`) fournit `isAuthenticated()`, `isOnline()`, `authenticate()`, `destroy()` pour un modèle utilisateur ; le squelette applicatif en hérite mais le projet de référence ne l'a pas activé.

---

## 9.7 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `auth()->attempt()` | à construire (aucun guard) |
| `JWT::encode` (tymon) | `AuthServiceProvider::generateToken()` |
| `auth:api` middleware | middleware maison `Tokenizer` |
| `Hash::make` | `password()` (helper) |
| `Auth::user()` | `Authenticate` / session applicative |

---

[⬅ Vues](08-vues-et-templates.md) · [Index](README.md) · [Suivant : API REST ➡](10-api-rest.md)

*Réalisation : IDOHOU Moubarack A.*
