# 13. Défauts constatés et correctifs

Ce chapitre recense les problèmes rencontrés **en exécutant réellement** Tonka 3.4.x (fondation 3.4.3, validation 3.3.0). Chaque entrée indique si elle a été corrigée localement, contournée dans l'application, ou seulement documentée.

> Les correctifs sous `vendor/` sont écrasés par `composer update` ou `composer install`. Gardez-les dans un patch versionné (voir 13.3).

---

## 13.1 Tableau récapitulatif

| # | Symptôme | Cause | Emplacement | Traitement |
|---|---|---|---|---|
| 1 | Fatal `Using $this when not in object context` à la moindre erreur de validation | `$errorLevel` d'instance lu depuis des méthodes statiques | `vendor/clicalmani/validation/src/Validator.php:243-260` | **Patch vendor** (statique) |
| 2 | `Task::all()` renvoie des modèles vides ; JSON à `null` ; Twig plante | `ScopeAll` n'appelle pas `hydrate()` | `vendor/.../Scope/ScopeAll.php` | **Contournement** : `(new Task)->get()` |
| 3 | `Task::findOrFail()` → `Class "Model not found" not found` | `ModelNotFoundException("Model not found")` traitée comme un nom de classe par le handler | `ScopeFindOrFail.php` + `RequestController::handleMissingResource` | **Contournement** : `find() ?? abort(404)` |
| 4 | `GET /api/tasks/999` → `TypeError: null given` | `InjectionLocator` avale `ModelNotFoundException` et laisse le paramètre nul | `vendor/.../Controllers/InjectionLocator.php:60-66` | **Patch vendor** (relance) |
| 5 | Réponses JSON en `Content-Type: text/html` | `sendJson()` écrit le corps sans envoyer d'en-tête | `vendor/.../Http/JsonResponse.php:31-33` | **Patch vendor** (header) |
| 6 | Middlewares de `App\Http\Kernel` jamais exécutés globalement | `$middleware['web' ǀ 'api']` sert de **registre d'alias**, pas de pile globale | `App\Http\Kernel` + `HandlesMiddleware` | **Documenté** : alias + `Route::group()->middleware()` |
| 7 | `Route::middleware('tokenizer')` seul ne protège rien | n'affecte que les routes enregistrées pendant `boot()` du middleware | `routes/api.php` | **Corrigé app** : `Route::group(...)` |
| 8 | `Unknow middleware tokenizer specified` | `exists()` exige `is_subclass_of($class, Middleware::class)` | `MiddlewareAccessor.php` | **Corrigé app** : `Tokenizer extends Middleware` |
| 9 | `$request->validate([...])` ne valide rien | l'argument `$signatures` est ignoré | `vendor/.../Http/Request.php:63-66` | **Contournement** : `Validator::make` |
| 10 | Erreur « The string 'title' is invalid » alors que le champ est absent | corps JSON non UTF-8 → `json_decode` nul → `$_REQUEST` vide ; message de règle masquant | `HttpRequest` (merge JSON) + `StringValidator::message()` | **Documenté** : vérifier l'encodage |
| 11 | Profilage activé malgré `0` dans `.env` | `"0"` est une chaîne vraie ; aucune conversion booléenne | `config/database.php:31,44` | **Documenté** : mettre `false` |
| 12 | Jeton JWT refusé selon sa longueur | padding `strlen % 4` au lieu de `(4 - len % 4) % 4` | `AuthServiceProvider.php:148` | **Documenté** (non patché) |
| 13 | `--dump` écrit au mauvais endroit ou échoue | chemin préfixé `database/manifests` + `.sql` ajouté ; dossier absent → `fopen` false | `migrate:entity` | **Documenté** : `mkdir -p`, `--dump nom` |
| 14 | Erreur fatale invisible derrière un HTTP 200 | serveur PHP intégré | environnement | **Documenté** : lire le terminal |
| 15 | `Access-Control-Allow-Credentials:` vide | test `isset()` sur `false` | `RouteServiceProvider::setHeaders()` | **Documenté** |
| 16 | `"0750000000"` devient `750000000` | `JSON_NUMERIC_CHECK` global | `JsonResponse::__json()` | **Documenté** : ne pas mettre de numéros en chaîne |
| 17 | `PUT`/`DELETE` impossibles depuis un formulaire HTML | pas de method spoofing | routeur | **Contourné** : routes POST dédiées |

---

## 13.2 Détail des correctifs vendor

### 13.2.1 Validation — niveau d'erreur statique

`vendor/clicalmani/validation/src/Validator.php`

```php
// avant
private ?int $errorLevel = null;
public static function getErrorLevel() : int
{
    return $this->errorLevel ?? self::ERROR_THROW; // fatal
}

// après
private static ?int $errorLevel = null;

public function __construct(int $error_level = self::ERROR_THROW)
{
    static::$errorLevel = $error_level;
}

public static function setErrorLevel(int $error_level = self::ERROR_THROW) : void
{
    static::$errorLevel = $error_level;
}

public static function getErrorLevel() : int
{
    return static::$errorLevel ?? self::ERROR_THROW;
}

public static function reset() : void
{
    static::$passed = [];
    static::$errors = [];
    static::$errorLevel = null;
}
```

Sans ce patch, **toute** validation en échec tue le processus : le framework n'est pas utilisable en l'état pour un formulaire.

### 13.2.2 Injection — ne pas avaler une 404

`vendor/clicalmani/foundation/src/Http/Controllers/InjectionLocator.php`

```php
} catch (\Throwable $e) {
    // Un modèle absent doit remonter jusqu'au handler 404 du RequestController.
    if ($e instanceof \Clicalmani\Core\Exceptions\ModelNotFoundException) throw $e;
    continue;
}
```

Sans ce patch, `GET /api/tasks/999` produit une `TypeError` (paramètre `Task $task` à `null`) au lieu d'une 404.

### 13.2.3 JSON — envoyer l'en-tête

`vendor/clicalmani/foundation/src/Http/JsonResponse.php`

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

Sans ce patch, tous les clients reçoivent `text/html`.

---

## 13.3 Conserver les patchs

Option recommandée : un fichier de patch appliqué après chaque installation.

```bash
# après modification du vendor
git diff vendor/ > patches/tonka-3.4.3.patch

# après un composer install/update
git apply patches/tonka-3.4.3.patch
```

Alternative plus robuste : `composer-patches` avec des URLs locales. Dans tous les cas, **vérifiez** après chaque mise à jour :

```bash
php -r "require 'vendor/autoload.php';" # autoload OK
curl -i http://localhost:8000/api/tasks  # Content-Type JSON
curl -i -X POST http://localhost:8000/api/tasks -H 'Content-Type: application/json' -d '{}' # 422, pas de fatal
```

---

## 13.4 Zones non vérifiées

Ces points ont été lus mais **pas exercés** ; ne les considérez pas comme validés :

- relations ORM (`hasMany`, `belongsTo`, pivots, eager loading `with()` / `load()`) ;
- `migrate:entity --alter` sur un schéma existant ;
- `migrate:fresh`, `db:clear`, `db:drop` (destructifs, non lancés) ;
- seeding (`db:seed`, `make:factory`) ;
- files d'attente `messenger:*` et planificateur `schedule:run` ;
- envoi de mail (`make:mail`, Mailer Twig) ;
- tests `php tonka test` ;
- `storage:link` ;
- upload de fichiers (`file`, `image`, `pdf`) ;
- événements applicatifs et subscribers ;
- sessions en base (`session:migrate`).

Chaque zone mérite un projet d'essai avant d'être documentée comme acquise.

---

## 13.5 Recommandations

1. **Épinglez les versions** : `composer.json` avec versions exactes (`3.4.3`, etc.), pas de `^`.
2. **Patchs versionnés** : sans quoi une mise à jour casse la validation, les 404 API et le JSON.
3. **`APP_KEY` dédiée** : longue, aléatoire, différente par environnement ; elle signe sessions et JWT.
4. **Ne pas exposer `/api/token`** en production.
5. **Vérifier l'UTF-8** des corps JSON côté client (surtout sous Windows).
6. **Préférer `(new Model)->get()`** à `all()` et `find() ?? abort(404)` à `findOrFail()`.
7. **Tester avec le terminal visible** : le serveur intégré masque les fatals derrière un 200.
8. **CORS** : origine précise + `allow_credentials` cohérent si vous utilisez des cookies.

---

## 13.6 Verdict

Tonka 3.4.3 est utilisable pour une application web + API simple **à condition** d'appliquer les trois patchs vendor (validation, injection, JSON) et de connaître les contournements ORM (`all`, `findOrFail`). Le reste des limitations relève de choix de conception (middlewares-alias, absence de method spoofing, pas de génération de documentation de routes) plus que de bugs bloquants.

---

[⬅ Projet de référence](12-projet-reference-taches.md) · [Index](README.md)

*Réalisation : IDOHOU Moubarack A.*
