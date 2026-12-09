# 17. tonka-router et Spark

`tonka/spark` (côté PHP) et `tonka-router` (côté JavaScript) remplacent `ziggy` : le serveur transmet au navigateur les routes nommées de l'application, et le front génère les URL à partir de ces noms au lieu de les coder en dur.

---

## 17.1 Côté serveur : les attributs Spark

La balise `@routes` du template racine injecte deux attributs sur la div `#app` :

```html
<div id='app'
     data-routes='{"url":"http:\/\/localhost:8000","port":80,"defaults":[],"routes":{…}}'
     data-currentroute='{"name":"home","uri":"\/\/","parameters":[],"methods":["get"]}'
     data-page='…'>
</div>
```

| Attribut | Contenu |
|---|---|
| `data-routes` | URL de base, port, routes nommées autorisées (URI, paramètres, verbes) |
| `data-currentroute` | Route correspondant à la requête courante |

Le filtrage est piloté par `config/spark.php`.

---

## 17.2 Configuration `only` / `except` / `groups`

```php
'only' => [
    ['name' => 'login',  'policy' => null],
    ['name' => 'logout', 'policy' => null],
    ['name' => 'home',   'policy' => null],
],

// 'except' => ['admin.*', 'horizon.*'],

'groups' => [
    'public' => ['home', 'about', 'contact'],
    'auth'   => ['dashboard', 'profile', 'settings'],
],
```

Règles de fonctionnement (lues dans `SparkRoutes.php`) :

- **aucune configuration** → aucune route n'est transmise (sécurité par défaut) ;
- **`only`** → seules les routes correspondantes sont transmises ; les jokers `*` sont acceptés ;
- **`except`** → tout est transmis sauf les motifs exclus ;
- **`groups`** → si `config('spark.group')` désigne un groupe, ses routes remplacent `only`/`except` ;
- une entrée `policy` n'est évaluée que si la classe est une sous-classe de `Clicalmani\Core\Auth\Contract`.

### Vérification du filtrage `only`

L'application de test définissait des routes `/__verify/login`, `/__verify/token`, `/__verify/debug` et `/__verify/whoami`. Le payload ne contenait **que** `home` :

```json
"routes": {
  "home": { "uri": "//", "parameters": [], "methods": ["get"] }
}
```

Les routes de vérification, pourtant enregistrées, n'ont pas été exposées : le filtre `only` fonctionne.

`login` et `logout` figurent dans la configuration mais **n'existent pas** dans `routes/web.php` ; ils sont donc absents du payload. Le kit ne fournit aucun écran de connexion.

### Vérification d'une politique Spark

Une politique `Contract` renvoyant `false` a été branchée sur `home` :

```php
'only' => [
    ['name' => 'home', 'policy' => \App\Auth\Policies\SparkHomePolicy::class],
],
```

Payload observé :

```json
{ "url": "http://localhost:8000", "port": 80, "defaults": [], "routes": [] }
```

La route a bien disparu. Après restauration de `'policy' => null`, `home` réapparaît. La politique fonctionne, à condition d'utiliser un `Contract` (même remarque que pour DriftQL : les contrats ne sont pas utilisables en écriture DriftQL, mais ils le sont ici).

Les modes `except` et `groups` n'ont pas été exercés : la configuration livrée utilise `only`.

---

## 17.3 Côté client : l'API Spark

`tonka-router` expose un singleton qui lit les attributs au chargement :

```ts
init() {
  rootEl = document.getElementById('app');
  setRoutesConfig(JSON.parse(rootEl.dataset.routes || '{}'));
  setCurrentRoute(JSON.parse(rootEl.dataset.currentroute || 'null'));
}
```

L'auto-initialisation est prévue au `DOMContentLoaded`. **Mais le kit ne l'importe nulle part** : `main.tsx` ne référence pas `tonka-router`, donc le module n'est jamais chargé et `window.routesConfig` reste `null`. Le correctif appliqué est une ligne :

```tsx
// resources/js/main.tsx
import 'tonka-router';
```

Après cet import, les valeurs suivantes ont été lues dans le navigateur (page d'accueil) :

```json
{
  "routesConfig": {
    "url": "http://localhost:8000",
    "port": 80,
    "defaults": [],
    "routes": { "home": { "uri": "//", "parameters": [], "methods": ["get"] } }
  },
  "currentRoute": { "name": "home", "uri": "//", "parameters": [], "methods": ["get"] },
  "routeHome": "http://localhost:8000//",
  "routeMissing": "#",
  "current": { "name": "home", "uri": "//", "parameters": [], "methods": ["get"] },
  "currentIsHome": true,
  "currentUrl": "http://localhost:8000//"
}
```

### API publique

| Fonction | Rôle | Comportement observé |
|---|---|---|
| `route(name, params)` | Génère une URL à partir du nom | `route('home')` → `http://localhost:8000//` |
| `route(name)` inconnue | Nom absent du payload | journalise `Route "login" not found.` et renvoie `#` |
| `current(name?)` | Route courante, ou test d'égalité | `current('home')` renvoie l'objet route |
| `currentUrl()` | URL de la route courante | `http://localhost:8000//` |
| `useRoute()` | Hook React renvoyant `route` | — |
| `useCurrentRoute()` | Hook lisant `usePage()` et synchronisant l'état | — |
| `sync(page)` | Resynchronise après une navigation Inertia | — |

Les hooks n'ont pas été exercés : la page d'accueil du kit ne les utilise pas.

---

## 17.4 Défauts constatés

| # | Symptôme | Détail | Portée |
|---|---|---|---|
| 1 | Double slash dans les URL | La route `home` a pour URI `//` ; `route('home')` et `currentUrl()` produisent `http://localhost:8000//` | Serveur (génération d'URI) |
| 2 | Port erroné | `port` vaut `80` alors que l'application écoute sur `8000` : `SparkRoutes` lit le port de la requête cliente (`client_url()`), pas celui de `APP_URL` | Serveur |
| 3 | Spark inactif par défaut | Sans `import 'tonka-router'`, aucun payload n'est lu côté client | Kit |
| 4 | `login` / `logout` annoncés mais absents | La configuration les liste, les routes n'existent pas | Kit |
| 5 | Groupes non utilisés | `public` / `auth` sont déclarés, aucun `spark.group` n'est défini | Configuration |

Le défaut 1 n'est pas seulement cosmétique : un double slash change l'URL canonique et peut casser la comparaison `current('home')` si le serveur normalise différemment. En pratique, `current('home')` fonctionne car les deux côtés utilisent la même URI `//`.

---

## 17.5 Utilisation recommandée

1. Importer `tonka-router` **avant** le rendu React (une ligne dans `main.tsx`).
2. Après une navigation Inertia, appeler `Spark.sync(page)` ou utiliser `useCurrentRoute()` dans un composant persistant (barre de navigation, fil d'Ariane).
3. Ne jamais coder une URL en dur : `route('home')` échoue proprement (`#` + message console) si la route n'est pas exposée, ce qui rend visible une erreur de configuration Spark.
4. Restreindre `only` au strict nécessaire : le payload est public (il est présent dans le HTML) et révèle les URI des routes autorisées.

*Réalisation : IDOHOU Moubarack A.*
