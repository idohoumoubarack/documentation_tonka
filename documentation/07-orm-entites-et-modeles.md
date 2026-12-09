# 7. ORM, entités et modèles

Tonka adopte une approche **entité d'abord** : la structure de la table est décrite en PHP avec des attributs, puis le modèle s'appuie dessus. Le paquet concerné est `clicalmani/database` **3.4.1**.

> Contrairement à Laravel, il n'y a pas de migrations horodatées par fichier : `migrate:entity` lit l'entité et génère le SQL.

---

## 7.1 L'entité

```php
namespace Database\Entities;

use Clicalmani\Database\DataTypes\{Boolean, Integer, Text, Timestamp, VarChar};
use Clicalmani\Database\Factory\{Entity, PrimaryKey, Property};

class TaskEntity extends Entity
{
    #[Property(length: 10, unsigned: true, autoIncrement: true), PrimaryKey]
    public Integer $id;

    #[Property(length: 191)]
    public VarChar $title;

    #[Property(nullable: true)]
    public ?Text $body;

    #[Property(default: false)]
    public Boolean $completed;

    #[Property]
    public Timestamp $created_at;
}
```

### Attributs

| Attribut | Rôle |
|---|---|
| `#[Property(...)]` | colonne : `length`, `unsigned`, `autoIncrement`, `nullable`, `default`, … |
| `#[PrimaryKey]` | clé primaire (simple ou composite) |
| `#[Index]` | index |
| `#[Unique]`, `#[Foreign]` | contraintes (voir le dossier `Factory`) |

### Types de données (`clicalmani/database/src/DataTypes`)

```
BigInt Binary Blob Boolean Char CharByte Date DateTime Decimal Double Enum
Fixed Geometry Integer Json LineString LongBlob LongText MediumBlob MediumInt
MediumText MultiLineString MultiPoint Numeric Point Polygone SRID Set SmallInt
Text Time Timestamp TinyBlob TinyInt TinyText VarBinary VarChar
```

Le type PHP (`int`, `string`, `bool` via `?Text`) est déduit du type de données ; il sert au transtypage à la lecture.

### SQL généré (vérifié)

Commande :

```bash
mkdir -p database/manifests
php tonka migrate:entity Task --dump tasks-dump
```

> Le chemin `--dump` est **préfixé** par `database/manifests` et l'extension `.sql` est ajoutée automatiquement : `--dump /chemin/absolu` ne fonctionne pas, et l'extension `.sql` en trop donne `.sql.sql`.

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

> Le fichier est écrit dans `database/manifests/` (dossier à créer au préalable, sinon `fopen` échoue et l'erreur remonte en `TypeError` peu explicite).

### Options de `migrate:entity`

```text
php tonka migrate:entity <model> [options]

-m, --manifest=MANIFEST   manifeste courant
-d, --dump=DUMP           écrit le SQL dans un fichier
-a, --alter               modifie une table existante (ALTER au lieu de CREATE)
```

---

## 7.2 Le modèle

```php
namespace App\Models;

use Clicalmani\Core\Acme\Model;

class Task extends Model
{
    protected string $table = 'tasks';
    protected string $entity = \Database\Entities\TaskEntity::class;
    protected string|array $primaryKey = 'id';
}
```

| Propriété | Rôle |
|---|---|
| `$table` | nom de table |
| `$entity` | classe d'entité |
| `$primaryKey` | clé primaire (chaîne ou tableau) |
| `$connection` | connexion (`on('autre')` pour basculer) |
| `$fillable` / `$guarded` | colonnes autorisées / protégées en affectation de masse |
| `$hidden` | attributs masqués en JSON |

### Accès aux colonnes

Les colonnes sont exposées par des accesseurs magiques :

```php
$task = Task::find(1);
echo $task->title;              // lecture
$task->completed = true;        // écriture (marque la ligne pour UPDATE)
```

Un accès en lecture passe par l'entité (`__get`) : type, valeur par défaut, hydratation. Un accès en écriture (`__set`) bascule l'entité en mode `ADD_RECORD` ou `UPDATE_RECORD`. **Une colonne inconnue** n'est pas rejetée : elle est stockée dans le sac `$attributes` (utile pour des champs calculés), ce qui peut masquer une faute de frappe.

---

## 7.3 Méthodes disponibles

Les méthodes statiques sont dispatchées vers des **scopes** (`ScopeFind`, `ScopeCreate`, …) par `Model::__callStatic()`.

### Lecture

| Appel | Résultat |
|---|---|
| `Task::find($id)` | modèle hydraté ou `null` |
| `Task::findOrFail($id)` | modèle ou exception `ModelNotFoundException` |
| `(new Task)->get()` | `Collection` de modèles **hydratés** |
| `Task::first()` | premier modèle |
| `Task::where('completed', true)->get()` | via les scopes `where`/`get` |
| `Task::count()`, `Task::sum('id')`, … | agrégats |
| `Task::paginate(15)` | pagination |

### Écriture

| Appel | Effet |
|---|---|
| `Task::create([...])` | affecte les champs puis `save()` |
| `$task->update([...])` | `UPDATE` ciblé, retourne le nombre de lignes affectées |
| `$task->save()` | insertion ou mise à jour selon l'état |
| `Task::destroy($ids)` | suppression par clé |
| `$task->delete()` | suppression de la ligne courante |
| `$task->softDelete()` / `restore()` | si `$deleted_at` est géré |

> `fill()` appelle lui-même `save()` : il ne se contente pas d'affecter les attributs.

### Événements

```php
$task->registerEvent('creating', fn ($model) => /* … */);
```

Les hooks `creating`, `created`, `updating`, `updated`, `deleting`, `deleted` sont émis par `Elegant` (`emit(...)`). Constat par lecture.

---

## 7.4 Scopes

Un scope est une classe `Clicalmani\Database\Factory\Models\Scope\ScopeXxx` implémentant `ScopeInterface`. Les scopes fournis :

```
All Avg Chunk ChunkById Count Create CreateOrFail Decrement Destroy Filter Find
FindMany FindOr FindOrFail First ForceDelete GetConnection GroupBy Having
Increment Join Lazy Limit Max Min OnlyTrashed OrWhereHas OrderBy Paginate
Pluck Query Select SelectRaw SetConnection SimplePaginate Skip Sum Truncate
Unless When Where WhereDoesntHave WhereExists WhereHas WhereIn WhereNotExists
WhereNotIn With WithExists WithTrashed WithoutTrashed
```

Un scope statique prend son premier argument en constructeur. Exemple :

```php
Task::where('completed', false)->orderBy('created_at', 'desc')->get();
```

### Deux pièges vérifiés

#### `all()` ne hydrate pas

```php
$tasks = Task::all();      // modèles avec la clé seulement, champs → null
$tasks = (new Task)->get(); // modèles hydratés
```

`ScopeAll` construit `new Task($id)` **sans** appeler `hydrate($row)`. Conséquence :

- `Task::all()` renvoie des modèles « vides » ;
- `jsonSerialize()` lit les attributs cachés → JSON de valeurs nulles ;
- Twig plante sur `__isset` d'une entité non hydratée.

> **Vérifié** : basculer sur `(new Task)->get()` a corrigé l'index web et l'API.

#### `findOrFail` n'est pas exploitable tel quel

`ScopeFindOrFail` lève `ModelNotFoundException("Model not found", 404)`. Le handler qui devrait produire une 404 interprète ce message comme un **nom de classe** et tente `new "Model not found"`.

Solution appliquée dans l'application :

```php
$task = Task::find($id) ?? abort(404);
```

> Correctif cadre également appliqué dans `InjectionLocator` pour que l'exception remonte au handler 404 sur les routes resource.

---

## 7.5 Relations

Les relations existent dans le paquet :

```
BelongsTo HasOne HasMany BelongsToMany HasOneThrough HasManyThrough
MorphTo MorphOne MorphMany MorphToMany MorphedByMany
```

Convention d'usage (constat par lecture) :

```php
class User extends Model
{
    public function tasks()
    {
        return $this->hasMany(Task::class, 'user_id');
    }
}

$user->tasks;   // __get détecte la méthode, voit une Relationship, appelle get()
```

`with()`, `load()`, `loadMissing()`, `whereHas()` et `withExists()` sont présents.

> **Non vérifié à l'exécution** dans le projet de référence : l'entité `Task` n'a pas de clé étrangère. À valider sur votre schéma avant de documenter des comportements fins (pivot, eager loading).

---

## 7.6 Requêtes directes

Le query builder est accessible :

```php
use Clicalmani\Core\Support\Facades\DB;

$rows = DB::table('tasks')->where('completed', 0)->get();
```

Également `Task::query()` (scope) pour partir du builder, et `$task->getBuilder()` pour l'inspecter.

---

## 7.7 Correspondance Laravel

| Laravel | Tonka |
|---|---|
| migration horodatée | `database/entities/*Entity.php` + `php tonka migrate:entity` |
| `Schema::create` | attributs `#[Property]`, `#[PrimaryKey]`, `#[Index]` |
| `Model::all()` | **buggé** ; `(new Model)->get()` |
| `Model::findOrFail()` | **buggé** ; `find() ?? abort(404)` |
| `Model::create()` | identique |
| `$model->update()` | identique |
| `$table->timestamps()` | champ `Timestamp` explicite |
| `SoftDeletes` | `softDelete()`, `restore()`, `withTrashed()` |

---

[⬅ Validation](06-validation.md) · [Index](README.md) · [Suivant : vues et templates ➡](08-vues-et-templates.md)

*Réalisation : IDOHOU Moubarack A.*
