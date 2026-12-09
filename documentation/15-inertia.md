# 15. Inertia dans Tonka

Inertia relie un backend PHP classique à un front React sans API JSON séparée : le premier chargement renvoie du HTML, les navigations suivantes renvoient uniquement un objet JSON décrivant la page. Tonka fournit cet adaptateur via `inertia/tonka-adapter` 1.2.6.

---

## 15.1 Activation

Dans `bootstrap/app.php` :

```php
return \Clicalmani\Core\Maker\Application::setup(rootPath: dirname(__DIR__))
            ->withMailer()
            ->withInertia()
            ->withEvents()
            ->run();
```

`withInertia()` enregistre les balises de template et le middleware Inertia.

---

## 15.2 Le template racine

`resources/views/app.twig.php` :

```twig
<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        @reactRefresh
        @vite('resources/css/app.css', 'resources/js/main.tsx')
        @inertiaHead
    </head>
    <body class="fs-6">
        @routes
        @inertia
    </body>
</html>
```

| Balise | Rôle |
|---|---|
| `@reactRefresh` | Injecte le préambule React Refresh de Vite en développement |
| `@vite(...)` | Injecte les balises CSS/JS servies par Vite (ou le manifeste en production) |
| `@inertiaHead` | Titre et balises `<head>` gérés par Inertia |
| `@routes` | Attributs Spark `data-routes` et `data-currentroute` (chapitre 17) |
| `@inertia` | Div racine `#app` avec `data-page` |

La même page contient aussi la balise CSRF utilisée par le client DriftQL :

```html
<meta name="csrf-token" content="373562…6c63">
```

---

## 15.3 Réponse HTML (premier chargement)

`GET /` renvoie un document complet. Extrait réel :

```html
<div id='app'
     data-page='{"component":"App","props":[],"url":"\/","version":"1490679493"}'
     data-routes='{"url":"http:\/\/localhost:8000","port":80,"defaults":[],"routes":{"home":{"uri":"\/\/","parameters":[],"methods":["get"]}}}'
     data-currentroute='{"name":"home","uri":"\/\/","parameters":[],"methods":["get"]}'>
</div>
```

Le composant est `App`, ce qui correspond au fichier `resources/js/pages/App.tsx`. La propriété `url` vaut `/`, et `version` est calculée par le serveur.

---

## 15.4 Réponse JSON (requête Inertia)

Avec l'en-tête `X-Inertia: true`, le serveur renvoie du JSON au lieu du HTML :

```http
GET / HTTP/1.1
X-Inertia: true
```

```http
HTTP/1.1 200 OK
x-inertia: true
vary: X-Inertia
content-type: application/json
```

```json
{
  "component": "App",
  "props": {
    "routes": {
      "home": { "uri": "//", "parameters": [], "methods": ["get"] }
    },
    "currentRoute": { "name": "home", "uri": "//", "parameters": [], "methods": ["get"] },
    "errors": {}
  },
  "url": "/",
  "version": "0207653941"
}
```

Trois props sont ajoutées automatiquement par l'adaptateur : `routes` et `currentRoute` (Spark), et `errors` (sac d'erreurs de validation). Elles sont partagées avec toutes les pages.

Le corps HTML et le corps JSON ne portent pas la même version (`1490679493` contre `0207653941`) : voir le défaut §15.6.

---

## 15.5 Le client React

`resources/js/main.tsx` :

```tsx
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'tonka-vite-plugin/helpers';
import { Client } from 'driftql-react';
import driftConfig from '../../driftql.config';
import 'tonka-router';

Client.init(driftConfig);

createInertiaApp({
  title: (title) => (title ? `${title} - Tonka` : 'Tonka'),
  resolve: name => resolvePageComponent(
    `./pages/${name}.tsx`,
    import.meta.glob('./pages/**/*.tsx', { eager: true }),
    []
  ),
  setup({ el, App, props }) {
    ReactDOM.createRoot(el).render(<App {...props} />);
  },
  progress: { color: '#F64E60' },
});
```

`resolvePageComponent` fait correspondre `component: "App"` au fichier `pages/App.tsx`. `Client.init(driftConfig)` configure le client DriftQL (chapitre 16).

---

## 15.6 Défauts constatés

### 15.6.1 Version instable à chaque requête

Deux requêtes `X-Inertia` consécutives sur la même page renvoient deux versions différentes :

```
requête 1 → "version":"6402133679"
requête 2 → "version":"0341626497"
```

Or le client Inertia compare la version reçue à celle qu'il connaît pour décider d'une navigation partielle ou d'un rechargement complet. Une version qui change à chaque requête provoque donc un **rechargement complet systématique** : le bénéfice des navigations Inertia est perdu.

Contournement possible côté application : fixer une version stable (par exemple un hash du manifeste d'assets) au lieu de la valeur calculée par l'adaptateur.

### 15.6.2 Erreur fatale après une réponse non-Inertia

Toute route qui renvoie autre chose qu'une réponse Inertia (JSON de test, réponse d'erreur) produit, après le corps utile, une erreur fatale :

```
Uncaught Error: Typed property Inertia\Response::$componentData
must not be accessed before initialization
in vendor/inertia/tonka-adapter/src/Response.php:60
```

Le corps utile est bien émis (le JSON est complet), mais la réponse se termine par cette erreur. En développement, elle pollue le terminal et le corps HTTP ; en production, elle peut exposer une trace. C'est un défaut de l'adaptateur, pas de l'application.

### 15.6.3 Navigations client non couvertes par ce starter

La page d'accueil du kit n'utilise aucun composant `Link` d'Inertia : elle ne contient que des liens externes. La navigation partielle (clic sans rechargement) n'a donc **pas pu être exercée** sur ce kit. Ce qui a été vérifié : le HTML initial, l'en-tête `X-Inertia`, la structure des props et le chargement des assets Vite. Pour tester la navigation, il faut ajouter une seconde page et un `<Link href="/autre">`.

---

## 15.7 Récapitulatif vérifié

| Élément | Valeur observée |
|---|---|
| Composant racine | `App` |
| URL de la page | `/` |
| Props partagées | `routes`, `currentRoute`, `errors` |
| En-têtes de réponse JSON | `x-inertia: true`, `vary: X-Inertia`, `content-type: application/json` |
| Assets | `http://localhost:5173/resources/js/main.tsx`, `.../resources/css/app.css` (200) |
| Version | Change à chaque requête (défaut) |
| Fatal de fin de réponse | Présent sur les réponses non-Inertia (défaut) |

*Réalisation : IDOHOU Moubarack A.*
