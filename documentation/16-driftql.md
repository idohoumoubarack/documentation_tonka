# 16. DriftQL : le pont de données

DriftQL permet à React d'interroger et de modifier les modèles Tonka **sans écrire de contrôleur ni d'API REST** : le client envoie une requête structurée à une URL construite à partir de l'action demandée, et le serveur la traduit en requêtes du query builder Tonka.

Version vérifiée : `tonka/driftql` **1.6.2**, client `driftql-react` **1.2.x**.

---

## 16.1 Anatomie du pont

Le pont est servi par un constructeur de routes dédié. Il faut l'enregistrer dans `config/routing.php` :

```php
'builders' => [
    \Clicalmani\Routing\Builder::class,
    \Tonka\DriftQL\RouteBuilder::class,
],
```

Sans cette ligne, les URL du pont renvoient **404**.

### URL

```
POST /{bridge_public_key}/{sha1(action)}
```

`bridge_public_key` est la valeur de `DRIFTQL_BRIDGE_PUBLIC_KEY`. L'action est reconnue par le **SHA-1 de son nom** :

| Action | SHA-1 | Pont utilisé |
|---|---|---|
| `store` | `3a21295d813c26eb287fc6b59454fb37858d63e6` | WriteBridge |
| `update` | `0a25ba5991316bdda4a9b3abcee2106016df28a0` | WriteBridge |
| `delete` | `9485989ff514b5106b7738850fd73c23e8c1e3f7` | DestroyBridge |
| `filters` | `9ce5ff458c686cc5e9436295af1c60fa27be6140` | SelectBridge |
| `get_total_with_filters` | `ba87e54ae30f5cde703bd0ca0aabf724c5d894dc` | SelectBridge |
| `verify_password` | `7e1ce208f34e8898a3ed7840431952ad64ef3d96` | PasswordVerifyBridge |

Un hash inconnu retombe sur SelectBridge. C'est pour cette raison qu'utiliser `sha1('store')` pour une lecture route en réalité vers WriteBridge (erreur facile à commettre ; elle a été commise pendant la vérification).

### Corps de requête

Le corps est un `multipart/form-data` avec des champs réservés :

| Champ | Contenu |
|---|---|
| `__dq_model` | Nom logique du modèle (`User`) |
| `__dq_query` | JSON de la requête : `wheres`, `orders`, `joins`, `groups`, `withs`, `havings`, `limit`, `offset` |
| `__dq_distinct` | `0` ou `1` |
| `__dq_id` | Identifiant cible (update, delete, find by id) |
| `__dq_by_id` | `1` pour une recherche par identifiant |

Les autres champs deviennent les valeurs du modèle lors d'une écriture.

---

## 16.2 Authentification et CSRF : deux verrous

Le pont est protégé par le middleware `web` (session + CSRF) puis par le middleware DriftQL. Dans les faits :

1. **Sans session utilisateur**, la requête reçoit une page **403** (le middleware DriftQL renvoie `unauthorized()`), même avec le bon `bridge_public_key`.
2. **Avec une session mais sans jeton CSRF**, la requête reçoit aussi une page **403** : c'est le middleware `Web` qui refuse tout `POST` dont `checkCSRFToken()` échoue.

Le client React envoie le jeton via un en-tête, lu depuis une balise meta :

```js
// driftql-react/dist/xhr.js
const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
defaultHeaders.append('X-CSRF-Token', csrfToken);
```

Côté serveur :

```php
// vendor/clicalmani/foundation/src/Http/Request.php:180
$token = $this->hasHeader('X-CSRF-Token') ? $this->header('X-CSRF-Token') : $this->{'csrf_token'};
return @ $token === csrf_token();
```

Deux conséquences pratiques pour les tests en ligne de commande :

- il faut conserver le **cookie de session** (`__SESSION_COOKIE__`) ;
- il faut envoyer l'en-tête **`X-CSRF-Token`** avec la valeur exacte de `csrf_token()`.

La value brute est une chaîne hexadécimale de 64 caractères. Attention : la réponse JSON de Tonka applique `JSON_NUMERIC_CHECK`, donc un jeton purement numérique peut s'afficher sous forme d'exposant (`3.16e+127`) si on l'expose tel quel ; préfixez-le (`T…`) dans une route de test pour le transporter sans transformation.

### Mettre en place une session de test

Le kit ne fournit ni login ni logout. Pour la vérification, deux routes temporaires ont été ajoutées, puis retirées du kit :

```php
Route::get('/__verify/login', static function () {
    $id = (int) ($_GET['id'] ?? 1);
    session('user:id', $id)->set();      // chaînage obligatoire (chapitre 14, §14.5)
    return response()->json(['authenticated' => true, 'id' => $id]);
});

Route::get('/__verify/token', static function () {
    return response()->json(['raw' => 'T' . csrf_token()]);
});
```

Le jeton est ensuite récupéré par :

```bash
TOK=$(curl -s -b jar.txt http://127.0.0.1:8000/__verify/token \
      | sed -n 's/.*"raw": *"T\([^"]*\)".*/\1/p')
```

---

## 16.3 Whitelist des modèles

DriftQL n'accepte que les modèles explicitement autorisés :

```php
// config/driftql.php
'whitelist' => [
    'allowed_models' => [
        'User' => \App\Models\User::class,
    ],
],
```

La liste doit être **indexée par nom logique** (`'User' => classe`). Une liste numérique (`[User::class]`) provoque `Model index 'User' is not allowed`.

---

## 16.4 Politiques d'accès

Le fichier de configuration accepte deux familles de politiques, et elles n'ont pas le même usage.

### Écriture : des classes `Request`

Pour `store`, `update` et `destroy`, la politique doit être une sous-classe de `Clicalmani\Core\Http\Request` :

```php
// app/Http/Requests/UserWritePolicy.php
namespace App\Http\Requests;

use Clicalmani\Core\Http\Request;

class UserWritePolicy extends Request
{
    public function authorize(): bool
    {
        return (bool) auth()?->id();
    }
}
```

```php
// config/driftql.php
\App\Models\User::class => [
    'store'   => \App\Http\Requests\UserWritePolicy::class,
    'update'  => \App\Http\Requests\UserWritePolicy::class,
    'destroy' => \App\Http\Requests\UserWritePolicy::class,
    'admin'   => null,
    'editor'  => ['column' => 'role', 'operator' => '!=', 'value' => 'admin'],
],
```

Le pont instancie la classe, lui injecte les paramètres (`make(request()->all())`), appelle `authorize()`, puis en fait la requête courante. C'est cette requête que `swap()` utilise pour remplir le modèle.

### Le piège des `Contract`

Une politique de type `Clicalmani\Core\Auth\Contract` est **inutilisable pour l'écriture** dans la version 1.6.2. `Bridge::getPolicy()` traite bien le contrat :

- si `authorize()` renvoie `false` → `Unauthorized access to model App\Models\User` ;
- si `authorize()` renvoie `true` → il ne retourne pas le contrat, et tombe sur une seconde exception :

```
Policy for model App\Models\User must be a subclass of
Clicalmani\Core\Http\Request or Tonka\DriftQL\Clicalmani\Core\Auth\Contract;
App\Contracts\UserWriteContract given
```

Autrement dit : refusé si faux, erreur si vrai. Utilisez une classe `Request` pour les actions d'écriture.

### Lecture : des filtres par rôle

Pour la lecture, la politique est un tableau `colonne / opérateur / valeur`, appliqué en `WHERE` supplémentaire selon le rôle de l'utilisateur connecté :

```php
$currentUserRole = auth()?->role ?? '';
$policy = $this->getConfig()['policies'][$modelClass][$currentUserRole] ?? null;
```

Si aucun filtre ne correspond au rôle, **aucun filtre n'est appliqué** (lecture complète). `'admin' => null` signifie donc « pas de restriction ».

Ce mécanisme suppose une colonne `role` sur le modèle utilisateur. **Le kit ne la fournit pas** : sans elle, `getCurrentUserRole()` lit un attribut inexistant et, de plus, casse sur un modèle non hydraté (chapitre 18). Pour vérifier la fonctionnalité, la colonne suivante a été ajoutée :

```sql
ALTER TABLE users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'editor';
UPDATE users SET role = 'admin' WHERE id IN (1, 3, 5);
```

et déclarée dans `database/entities/UserEntity.php` :

```php
#[Property(length: 20)]
public VarChar|string $role = 'editor';
```

Résultat mesuré, même requête (`filters`, `offset: 200`) :

| Utilisateur | Rôle | Lignes retournées |
|---|---|---|
| id 2 | `editor` | **150** (les 3 admins sont exclus) |
| id 1 | `admin` | **153** (aucun filtre) |

---

## 16.5 Lecture : requête et résultats

Exemple de lecture (action `filters`) :

```bash
KEY=$DRIFTQL_BRIDGE_PUBLIC_KEY
HF=$(echo -n filters | sha1sum | cut -d' ' -f1)

curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X POST "http://127.0.0.1:8000/$KEY/$HF" \
  -F "__dq_model=User" \
  -F '__dq_query={"wheres":[],"havings":[],"joins":[],"orders":[],"groups":[],"withs":[],"limit":3,"offset":2}' \
  -F "__dq_distinct=0"
```

Réponse (tronquée) :

```json
{
  "success": true,
  "data": [
    { "id": 1, "username": "admin", "email": "alice@example.com", "password": "$2y$12$…" },
    { "id": 2, "username": "…", "email": "…", "password": "…" }
  ]
}
```

Une recherche par identifiant utilise `__dq_by_id=1` et `__dq_id=…` ; la limite est alors forcée à 1 côté serveur.

### Le défaut `limit` / `offset`

`SelectBridge` appelle `limit($query['offset'], $query['limit'])`, alors que `DBQuery::limit(int $count = 1)` n'accepte **qu'un seul argument**. Résultat : c'est `offset` qui devient la limite, et `limit` est ignoré.

Mesures (modèle `User`, 153 lignes) :

| `limit` | `offset` | Lignes reçues |
|---|---|---|
| 3 | 0 | **0** (`LIMIT 0`) |
| 3 | 2 | **2** |
| 3 | 50 | **50** |
| 500 | 0 | **0** |
| 3 | 1000 | **153** (toutes) |

Deux conséquences :

- une pagination classique (`page × perPage`) ne peut pas fonctionner telle quelle ;
- les plafonds `max_limit` et `max_offset` de `config/driftql.php` ne sont **pas appliqués** : `offset` n'est jamais plafonné, et `default_limit` ne sert pas non plus. Omettre `limit`/`offset` déclenche une erreur de validation, qui elle-même plante (voir plus bas).

### Autres défauts de lecture

| Symptôme | Détail |
|---|---|
| Mot de passe exposé | Chaque ligne renvoie `password` (hash bcrypt pour les comptes semés). L'entité ne masque rien ; il faut un `select` de colonnes ou une transformation côté client. |
| Colonne inconnue | Toute erreur de validation (colonne inexistante, champ requis absent) provoque `Using $this when not in object context` dans `vendor/clicalmani/validation/src/Validator.php:248`. L'erreur de validation ne peut donc pas être renvoyée proprement. |
| `orders` en tableau | Le format attendu par `applyOrderBy` ne couvre pas les tableaux d'objets ; une forme non prévue lève une `TypeError` dans `ScopeOrderBy::__construct` (attendu : chaîne). |

---

## 16.6 Écriture : store, update, delete

Les trois opérations ont été exécutées avec succès sur `User`, session authentifiée et CSRF valide.

### Création

```bash
HS=$(echo -n store | sha1sum | cut -d' ' -f1)

curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X POST "http://127.0.0.1:8000/$KEY/$HS" \
  -F "__dq_model=User" \
  -F "username=dave" -F "first_name=Dave" -F "last_name=Bowman" \
  -F "email=dave@zeta.test" -F "phone=0611223344" \
  -F "password=secrethash" -F "gender=male"
```

```json
{
  "success": true,
  "data": {
    "id": 154,
    "username": "dave",
    "first_name": "Dave",
    "last_name": "Bowman",
    "phone": 611223344,
    "email": "dave@zeta.test",
    "birth_day": null,
    "gender": "male",
    "max_loans_allowed": 5,
    "password": "secrethash"
  }
}
```

Deux constats importants :

- le mot de passe est stocké **en clair** : DriftQL ne hashe rien. Le hachage doit être fait côté application (ou le champ doit être exclu du pont) ;
- le téléphone `0611223344` devient `611223344` : le zéro initial est perdu (stockage entier / coercition JSON numérique).

### Mise à jour

```bash
HU=$(echo -n update | sha1sum | cut -d' ' -f1)

curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X PATCH "http://127.0.0.1:8000/$KEY/$HU" \
  -F "__dq_model=User" -F "__dq_id=154" \
  -F "first_name=David" -F "max_loans_allowed=9"
```

La réponse renvoie l'instance mise à jour ; en base, `first_name` vaut bien `David` et `max_loans_allowed` vaut `9`. La réponse est toutefois suivie d'une erreur fatale `PDOException: There is no active transaction` (`DB.php:337`) : la transaction a été validée, puis refermée une seconde fois au moment de l'arrêt de la réponse.

### Suppression

Pour `delete`, les paramètres `__dq_id` et `__dq_model` sont attendus **dans l'URL** (le constructeur de route les valide comme segments) :

```bash
HD=$(echo -n delete | sha1sum | cut -d' ' -f1)

curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X DELETE "http://127.0.0.1:8000/$KEY/$HD?__dq_id=154&__dq_model=User"
```

```json
{ "success": true, "data": true }
```

Contrôle en base : `SELECT COUNT(*) FROM users WHERE id = 154` renvoie **0**.

---

## 16.7 Côté React

```tsx
import { useElegant } from 'driftql-react';

const { all, find, delete: deleteUser } = useElegant<User>('User');

all().then(setUsers);
await deleteUser(id);
```

Le client est initialisé une fois dans `main.tsx` avec `driftql.config.ts` (URL de base, clé publique, modèle). Il ajoute automatiquement `X-CSRF-Token` à partir de la balise meta.

---

## 16.8 Récapitulatif des défauts DriftQL

| # | Symptôme | Cause | Portée |
|---|---|---|---|
| 1 | Politique `Contract` impossible en écriture | `getPolicy()` exige un `Request` et lève une exception même si le contrat autorise | Pont |
| 2 | `limit` ignoré, `offset` = nombre de lignes | `limit(offset, limit)` sur une méthode à un seul argument | Lecture |
| 3 | Plafonds `max_limit` / `max_offset` inopérants | jamais appliqués dans `executeQuery` | Sécurité |
| 4 | `default_limit` inopérant | validation requise au lieu d'une valeur par défaut | Lecture |
| 5 | Mot de passe renvoyé | aucune liste de colonnes imposée | Sécurité |
| 6 | Erreur de validation = fatal | `Validator.php:248`, `$this` statique | Toutes |
| 7 | `orders` tableau → `TypeError` | `ScopeOrderBy` attend une chaîne | Lecture |
| 8 | Mot de passe stocké en clair | aucune règle de hachage dans le pont | Écriture |
| 9 | Fatal « no active transaction » après update | double clôture de transaction | Écriture |
| 10 | Fatal `componentData` après chaque réponse | adaptateur Inertia | Réponses |

*Réalisation : IDOHOU Moubarack A.*
