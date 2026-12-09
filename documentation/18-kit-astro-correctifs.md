# 18. Kit Astro : correctifs et annexe de reproduction

Ce chapitre regroupe les correctifs appliqués au kit pour que ses fonctions annoncées marchent, les défauts restants à porter en amont, et les commandes exactes qui permettent de refaire les mesures.

---

## 18.1 Correctifs appliqués au kit

| # | Fichier | Modification | Pourquoi |
|---|---|---|---|
| 1 | `config/routing.php` | ajout de `\Tonka\DriftQL\RouteBuilder::class` aux `builders` | sans lui, le pont DriftQL renvoie 404 |
| 2 | `config/driftql.php` | whitelist indexée par nom (`'User' => …`) | une liste numérique est refusée |
| 3 | `config/driftql.php` | clés `store` / `update` / `destroy` vers une classe `Request` | les contrats sont inutilisables en écriture |
| 4 | `app/Http/Requests/UserWritePolicy.php` | nouvelle politique `Request` | autorise l'écriture pour un utilisateur connecté |
| 5 | `app/Providers/AuthServiceProvider.php` | `createUser()` hydrate le modèle et son entité | évite `attributeExists() on null` |
| 6 | `database/entities/UserEntity.php` + `users.role` | colonne `role` | rend les politiques par rôle applicables |
| 7 | `resources/js/main.tsx` | `import 'tonka-router'` | sans import, Spark reste inactif |

### 18.1.1 Builder DriftQL

```php
// config/routing.php
'builders' => [
    \Clicalmani\Routing\Builder::class,
    \Tonka\DriftQL\RouteBuilder::class,
],
```

### 18.1.2 Politique d'écriture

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

### 18.1.3 Hydratation de l'utilisateur connecté

```php
// app/Providers/AuthServiceProvider.php
public function createUser(mixed $user_id = NULL) : static
{
    $this->user_id = $user_id ?: $this->user_id;
    $this->user = \App\Models\User::find($this->user_id)
        ?? new \App\Models\User((int) $this->user_id);
    // Sans hydratation, toute lecture d'attribut (role) casse sur entityInstance null.
    $this->user->getEntity();
    return $this;
}
```

Sans ce correctif, `auth()?->role` déclenche :

```
Call to a member function attributeExists() on null
in vendor/clicalmani/database/src/Factory/Models/AbstractModel.php:735
```

car `AbstractModel::attributeExists()` utilise directement `$this->entityInstance` au lieu de passer par `getEntity()`.

### 18.1.4 Colonne `role`

```sql
ALTER TABLE users ADD COLUMN role VARCHAR(20) NOT NULL DEFAULT 'editor';
UPDATE users SET role = 'admin' WHERE id IN (1, 3, 5);
```

```php
// database/entities/UserEntity.php
#[Property(length: 20)]
public VarChar|string $role = 'editor';
```

La propriété doit accepter `string` en union, sinon PHP refuse la valeur par défaut (`Cannot use string as default value for property … VarChar`).

---

## 18.2 Défauts restants à porter en amont

Ces défauts sont dans `vendor/` et n'ont pas été corrigés ici. Ils sont reproductibles avec l'annexe.

| # | Symptôme | Emplacement | Nature |
|---|---|---|---|
| 1 | Politique `Contract` rejetée en écriture DriftQL même si `authorize()` est vrai | `tonka/driftql/src/Bridge.php:65-95` | logique |
| 2 | `limit` ignoré, `offset` utilisé comme limite | `tonka/driftql/src/SelectBridge.php:347` + `database/src/DBQuery.php:597` | signature |
| 3 | `max_limit`, `max_offset`, `default_limit` non appliqués | `SelectBridge::executeQuery()` | sécurité |
| 4 | Mot de passe renvoyé par les lectures | `SelectBridge` (aucune sélection de colonnes) | sécurité |
| 5 | Écriture stocke le mot de passe en clair | `WriteBridge::swap()` | sécurité |
| 6 | Toute erreur de validation plante | `validation/src/Validator.php:248` (`$this` statique) | fatal |
| 7 | `orders` en tableau d'objets → `TypeError` | `ScopeOrderBy::__construct` | type |
| 8 | Fatal « no active transaction » après update | `database/src/DB.php:337` | transaction |
| 9 | Fatal `Inertia\Response::$componentData` après les réponses non-Inertia | `inertia/tonka-adapter/src/Response.php:60` | fatal |
| 10 | Version Inertia différente à chaque requête | adaptateur Inertia | cache/navigation |
| 11 | URI de route `//` et port `80` | `tonka/spark/src/TemplateTags/SparkRoutes.php` | génération |
| 12 | Spark non chargé par le kit | `resources/js/main.tsx` | intégration |
| 13 | `login` / `logout` exposés en configuration sans route | `config/spark.php` | cohérence |

Le défaut 6 est le même que celui documenté au chapitre 13 (partie 1) pour la validation : il n'a pas été patché ici, afin que les mesures reflètent le comportement réellement livré.

---

## 18.3 Annexe : reproduire les mesures

### 18.3.1 Routes de vérification (temporaires)

À ajouter en haut de `routes/web.php`, **uniquement pour les tests** :

```php
Route::get('/__verify/login', static function () {
    $id = (int) ($_GET['id'] ?? 1);
    session('user:id', $id)->set();
    return response()->json(['authenticated' => true, 'id' => $id]);
});

Route::get('/__verify/token', static function () {
    return response()->json(['raw' => 'T' . csrf_token()]);
});

Route::get('/__verify/whoami', static function () {
    return response()->json([
        'auth' => auth()?->id(),
        'session' => session('user:id')->get(),
        'role' => auth()?->role,
    ]);
});
```

Elles ont été retirées du kit après vérification. Ne les laissez pas en production : `login` accepte n'importe quel identifiant.

### 18.3.2 Séquence complète

```bash
cd ecosysteme/astro
php -S 127.0.0.1:8000 server.php &
npm run dev -- --host 127.0.0.1 &

KEY=$(grep DRIFTQL_BRIDGE_PUBLIC_KEY .env | cut -d= -f2 | tr -d ' "')
HF=$(echo -n filters | sha1sum | cut -d' ' -f1)
HS=$(echo -n store   | sha1sum | cut -d' ' -f1)
HU=$(echo -n update  | sha1sum | cut -d' ' -f1)
HD=$(echo -n delete  | sha1sum | cut -d' ' -f1)

# 1. session
curl -s -c jar.txt "http://127.0.0.1:8000/__verify/login?id=2"

# 2. jeton CSRF
TOK=$(curl -s -b jar.txt http://127.0.0.1:8000/__verify/token \
      | sed -n 's/.*"raw": *"T\([^"]*\)".*/\1/p')

# 3. lecture (filters)
curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X POST "http://127.0.0.1:8000/$KEY/$HF" \
  -F "__dq_model=User" \
  -F '__dq_query={"wheres":[],"havings":[],"joins":[],"orders":[],"groups":[],"withs":[],"limit":3,"offset":2}' \
  -F "__dq_distinct=0"

# 4. création (store)
curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X POST "http://127.0.0.1:8000/$KEY/$HS" \
  -F "__dq_model=User" \
  -F "username=dave" -F "first_name=Dave" -F "last_name=Bowman" \
  -F "email=dave@zeta.test" -F "phone=0611223344" \
  -F "password=secrethash" -F "gender=male"

# 5. mise à jour (update)
curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X PATCH "http://127.0.0.1:8000/$KEY/$HU" \
  -F "__dq_model=User" -F "__dq_id=154" -F "first_name=David"

# 6. suppression (delete)
curl -s -b jar.txt -H "X-CSRF-Token: $TOK" \
  -X DELETE "http://127.0.0.1:8000/$KEY/$HD?__dq_id=154&__dq_model=User"
```

### Résultats attendus

| Étape | Résultat |
|---|---|
| 1 | `{"authenticated": true, "id": 2}` |
| 2 | jeton hexadécimal de 64 caractères |
| 3 | `{"success": true, "data": [ … 2 lignes … ]}` |
| 4 | `{"success": true, "data": { "id": 154, … }}` |
| 5 | `{"success": true, "data": { "id": 154, "first_name": "David", … }}` |
| 6 | `{"success": true, "data": true}` |

Chaque réponse JSON est suivie de l'erreur fatale Inertia décrite au chapitre 15 ; le corps utile reste complet. En ligne de commande, coupez à la première balise `<br` pour parser le JSON.

### 18.3.3 Vérifier la session et le rôle

```bash
curl -s -b jar.txt http://127.0.0.1:8000/__verify/whoami
# {"auth":2,"session":2,"role":"editor"}
```

Si `session` vaut `null`, la cause la plus probable est `session('user:id', $id)` suivi d'un `set()` séparé (chapitre 14, §14.5).

---

## 18.4 Durcir avant la production

Le kit est un point de départ, pas une application sécurisée. Avant toute exposition :

1. **Ne pas exposer le pont DriftQL sans authentification réelle.** Le middleware l'exige, mais le kit ne fournit ni login ni inscription ; les routes de test ci-dessus ne doivent pas rester.
2. **Hasher les mots de passe côté serveur.** DriftQL stocke les valeurs telles quelles. Interdisez `password` dans les contrats d'écriture ou hashez-le avant l'appel.
3. **Masquer les colonnes sensibles en lecture.** DriftQL renvoie toutes les colonnes, y compris `password`.
4. **Appliquer des plafonds côté serveur.** `max_limit` / `max_offset` sont configurés mais inopérants : ajoutez un contrôle dans un middleware ou corrigez `SelectBridge`.
5. **Activer `strict_column_check`** une fois les erreurs de validation réparées, pour refuser toute colonne inconnue proprement.
6. **Tourner la clé du pont** (`DRIFTQL_BRIDGE_PUBLIC_KEY`) en cas de fuite : elle figure dans les URL, donc dans les journaux et l'historique navigateur.
7. **Servir en HTTPS** et ajuster les attributs de cookie de session (`secure`, `samesite`).
8. **Limiter Spark** au strict nécessaire : le payload `data-routes` est public.
9. **Rejouer les correctifs `vendor/`** après chaque `composer update` (chapitre 13, §13.2) : ils sont écrasés.

---

## 18.5 Limites de cette vérification

Pour rester exact, voici ce qui n'a **pas** été exercé :

- `verify_password` et `get_total_with_filters` (ponts dédiés) ;
- le mode `except` et les groupes Spark (`spark.group`) ;
- la navigation partielle Inertia (aucun `<Link>` dans le kit) ;
- les hooks React `useRoute` / `useCurrentRoute` ;
- l'option `paginate` de SelectBridge ;
- les relations DriftQL (`withs`, `joins`, clés `Ressource.attribut`).

Ces points sont documentés à partir du code source, mais ne sont pas couverts par une exécution.

*Réalisation : IDOHOU Moubarack A.*
