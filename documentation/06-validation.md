# 6. Validation

Tonka fournit une validation par chaînes de règles (« signatures »), dans le paquet `clicalmani/validation` **3.3.0**. Elle ressemble à Laravel dans l'esprit, mais avec des différences importantes — dont un bug bloquant corrigé localement.

---

## 6.1 Utilisation de base

```php
use Clicalmani\Validation\Validator;

$validator = Validator::make([
    'title' => 'required|string|min:3|max:191',
    'body'  => 'nullable|string',
], $request->all(), Validator::ERROR_SILENCE);

if ($validator->fails()) {
    return response()->status(422)->json(['errors' => $validator->errors()]);
}

$validated = $validator->validated();
```

### Signature de `make()`

```php
Validator::make(
    array $signatures,
    array $inputs = [],
    int   $error_level = self::ERROR_SILENCE
): self
```

- `$inputs` vide → `Request::current()->all()` ;
- l'état statique (`$errors`, `$passed`) est remis à zéro à chaque appel ;
- `$inputs` est **modifié par référence** (assainissement : trim, hash, etc.) et `validated()` renvoie les valeurs après traitement.

### API du validateur

| Méthode | Rôle |
|---|---|
| `fails()` / `passes()` | résultat global |
| `errors()` | `['champ' => 'message']` |
| `validated()` | données assainies |
| `hasErrors()` | statique |
| `reset()` | vide erreurs et paramètres déjà validés |

---

## 6.2 Niveaux d'erreur

```php
Validator::ERROR_WARNING = 0;  // écrit dans le log
Validator::ERROR_SILENCE = 1;  // collecte seulement (défaut)
Validator::ERROR_THROW   = 2;  // lève ValidationException
```

> **Attention** : le niveau est **statique** (`private static ?int $errorLevel`). Un `Validator::make(..., ERROR_THROW)` influence tous les validateurs tant que l'état n'est pas réinitialisé.

Le niveau décide du comportement dans `Rule::log()` :

| Niveau | Effet |
|---|---|
| `ERROR_SILENCE` | `break` : le message est stocké, rien d'autre |
| `ERROR_WARNING` | `Log::warning($message, …)` |
| `ERROR_THROW` | `throw new ValidationException($message)` |

Si `X-Inertia` est présent, les erreurs sont écrites en session (`errors` ou bag nommé via `X-Inertia-Error-Bag`) quel que soit le niveau.

---

## 6.3 Règles disponibles

Chaque règle est une classe de `Clicalmani\Validation\Rules`, enregistrée dans le `Kernel` du paquet.

| Argument | Classe | Exemple |
|---|---|---|
| `string` | `StringValidator` | `required|string|min:3|max:191` |
| `string[]` | `StringsValidator` | `required|string[]` |
| `email` | `EmailValidator` | `required|email` |
| `url` | `UrlValidator` | `required|url` |
| `int` / `integer` | `IntValidator` / `IntegerValidator` | `required|integer|min:1` |
| `float` | `FloatValidator` | `required|float` |
| `numeric` | `NumericValidator` | `required|numeric` |
| `numeric[]` | `NumericsValidator` | `numeric[]` |
| `num` / `number` | `NumValidator` / `NumberValidator` | `number` |
| `number[]` | `NumbersValidator` | `number[]` |
| `bool` / `boolean` | `BoolValidator` / `BooleanValidator` | `boolean` |
| `date` / `datetime` | `DateValidator` / `DateTimeValidator` | `required|date` |
| `enum` | `EnumValidator` | `enum:a,b,c` |
| `in` / `not_in` | `InValidator` / `NotInValidator` | `in:draft,published` |
| `json` / `json[]` | `JsonValidator` / `JsonsValidator` | `json` |
| `regexp` | `RegExpValidator` | `regexp:/^[a-z]+$/` |
| `alpha` | `AlphaValidator` | `alpha` |
| `password` | `PasswordValidator` | `password` |
| `file` / `image` / `pdf` | `FileValidator` / `ImageValidator` / `PDFValidator` | `image` |
| `id` | `IDValidator` | `id` |

### Arguments communs

Ces jetons ne sont **pas** des règles, mais des modificateurs :

| Jeton | Effet |
|---|---|
| `required` | champ obligatoire |
| `nullable` | `null` ou chaîne vide → `null`, validation de type ignorée |
| `sometimes` | champ absent accepté (mis à `null`) |
| `hash` | la valeur validée est hachée (`password()`) avant stockage |
| `confirm` | exige `<champ>_confirmation` identique |

---

## 6.4 Options

Syntaxe : `option:valeur`, séparées par `|`. Les options valides dépendent de la règle ; une option inconnue lève :

```text
ValidationException: min est une option invalide pour la règle string…
```

### Options de `string`

| Option | Exemple | Effet |
|---|---|---|
| `min` | `string|min:3` | longueur minimale |
| `max` | `string|max:191` | longueur maximale |
| `length` | `string|length:10` | longueur exacte |
| `pattern` | `string|pattern:/^[a-z]+$/` | regex |
| `noSpace`, `noSpecial` | drapeaux | restrictions de caractères |
| `trim`, `lower`, `upper`, `ucfirst`, `ucwords` | drapeaux | assainissement |
| `strip_tags`, `htmlspecialchars` | drapeaux | échappement |
| `message` | `string|min:3|message:"Trop court"` | message personnalisé |

> Les options booléennes s'écrivent sans valeur (`noSpace`) ; le moteur les normalise en `true`.

### Messages

Un message par défaut est construit par la règle. `message` le remplace et accepte `{param}`, `{value}` et des placeholders propres à la règle (`{min}` pour `string`).

---

## 6.5 Portée réelle : **une seule règle de type par champ**

`Validator::getArgument()` prend le **premier** jeton qui n'est pas un argument commun :

```php
public static function getArgument(string $pattern) : ?string
{
    return self::getArguments($pattern)
            ->filter(fn(string $argument) => ! in_array($argument, Rule::getDefaultArguments()))
            ->first();
}
```

Les jetons suivants sont traités comme des **options**. Donc :

```php
'email' => 'required|string|email'   // ✗ « email » est lu comme une option de « string »
'email' => 'required|email'          // ✓
'title' => 'required|string|min:3'   // ✓ min est une option de string
```

> Constat par lecture, cohérent avec le fonctionnement observé. Une règle composite (`string` + `email`) doit être exprimée par l'option native (`string|pattern:…`) ou par une règle dédiée.

---

## 6.6 Le bug bloquant de la 3.3.0 (corrigé localement)

Dans la version publiée, `Validator` déclarait :

```php
private ?int $errorLevel = null;                 // instance
public static function getErrorLevel() : int
{
    return $this->errorLevel ?? self::ERROR_THROW;   // $this en contexte statique
}
```

Résultat : **toute validation en échec provoquait un fatal** :

```text
Fatal error: Uncaught Error: Using $this when not in object context
in vendor/clicalmani/validation/src/Validator.php:248
```

Correctif appliqué :

```php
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

> **Vérifié après correctif** : les 422 renvoient bien `{"errors": {...}}` au lieu de tuer le processus. Ce patch est écrasé par `composer update` : voir chapitre 13.

---

## 6.7 Validation d'une requête (`Request`)

### Sous-classe de requête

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

    public function messages() : array
    {
        return ['title.min' => 'Le titre est trop court.'];
    }

    public function authorize() : bool
    {
        return true;
    }
}
```

Le pipeline d'injection appelle `authorize()`, `prepareForValidation()`, `signatures()` puis valide ; en cas d'échec, la réponse 422 est produite avant le contrôleur.

### `validate()` ignore son argument

```php
public function validate(?array $signatures = []) : array
{
    return $this->getValidator()->validated();
}
```

`$request->validate(['title' => 'required'])` **ne valide rien**. Trois voies correctes :

1. `signatures()` dans une sous-classe ;
2. attribut `#[AsValidator([...])]` sur l'action ;
3. `Validator::make(...)` explicite (choix du projet de référence).

### Attribut `AsValidator`

```php
use Clicalmani\Validation\AsValidator;

#[AsValidator(['title' => 'required|string|min:3|max:191'])]
public function store(RequestInterface $request) : ResponseInterface
{
    // …
}
```

---

## 6.8 Messages observés

Avec la règle `'title' => 'required|string|min:3|max:191'` :

| Entrée | Réponse |
|---|---|
| champ absent | 422, message « required » |
| `"ab"` | `{"errors":{"title":"The string must be at least 3 characters long."}}` |
| `"Hello"` | passe |
| `"éàü"` valide UTF-8 | passe |
| corps JSON malformé | champs vides → erreur de type générique |

> **Piège vérifié** : `StringValidator::message()` renvoie le **premier** message d'erreur de la règle. Si le corps JSON est invalide (octets non UTF-8), le champ est absent ; l'erreur affichée peut être « The string 'title' is invalid » au lieu de « required », ce qui masque la vraie cause. Toujours vérifier l'encodage du corps envoyé.

---

## 6.9 Exemple complet vérifié (API)

```php
$validator = Validator::make([
    'title' => 'required|string|min:3|max:191',
    'body'  => 'nullable|string',
], $request->all(), Validator::ERROR_SILENCE);

if ($validator->fails()) {
    return response()->status(422)->json(['errors' => $validator->errors()]);
}

$task = Task::create([
    'title'     => $validator->validated()['title'],
    'body'      => $validator->validated()['body'] ?? null,
    'completed' => false,
]);

return response()->status(201)->json($task);
```

Résultat mesuré :

```text
POST /api/tasks {"title":"Acheter du pain"}   → 201 + tâche
POST /api/tasks {"title":"ab"}                → 422
POST /api/tasks {}                            → 422
```

---

## 6.10 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| `$request->validate([...])` | **buggé** ; `Validator::make(...)` |
| `Validator::make($data, $rules)` | ordre inversé : `Validator::make($rules, $data)` |
| `$validator->fails()` / `errors()` / `validated()` | identiques |
| `FormRequest` | sous-classe de `Request` + `signatures()` |
| `Rule::in([...])` | `in:a,b,c` |
| `required_if`, `exists`, `unique` | non trouvés dans le paquet 3.3.0 |

---

[⬅ Contrôleurs](05-controleurs-requetes-reponses.md) · [Index](README.md) · [Suivant : ORM ➡](07-orm-entites-et-modeles.md)

*Réalisation : IDOHOU Moubarack A.*
