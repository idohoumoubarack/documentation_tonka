import { fileURLToPath, URL } from 'node:url'
import { defineConfig } from 'vitepress'

export default defineConfig({
  lang: 'fr-FR',
  title: 'Tonka',
  titleTemplate: ':title · Documentation vérifiée',
  description:
    'Manuel de référence en français du framework PHP Tonka 3.4.x : routage, middlewares, ORM, validation, API REST, JWT et CLI. Comportements vérifiés à l’exécution.',
  srcDir: 'src',
  vite: {
    publicDir: fileURLToPath(new URL('../public', import.meta.url))
  },
  lastUpdated: true,
  head: [
    ['link', { rel: 'icon', type: 'image/png', href: '/favicon.png' }],
    ['meta', { name: 'theme-color', content: '#EA453A' }],
    ['meta', { property: 'og:type', content: 'website' }],
    ['meta', { property: 'og:locale', content: 'fr_FR' }],
    ['meta', { property: 'og:title', content: 'Tonka · Documentation vérifiée' }],
    [
      'meta',
      {
        property: 'og:description',
        content:
          'Le manuel Tonka 3.4.x écrit à partir d’une application réellement exécutée.'
      }
    ]
  ],
  themeConfig: {
    logo: {
      light: '/tonka-mark.png',
      dark: '/tonka-mark-dark.png'
    },
    siteTitle: 'Tonka · Documentation',
    nav: [
      { text: 'Guide', link: '/01-installation-et-configuration' },
      { text: 'API', link: '/10-api-rest' },
      { text: 'Référence', link: '/12-projet-reference-taches' },
      { text: 'Défauts', link: '/13-defauts-constates-et-correctifs' }
    ],
    sidebar: [
      {
        text: 'Découvrir',
        items: [
          { text: 'Présentation', link: '/' },
          {
            text: 'Installation et configuration',
            link: '/01-installation-et-configuration'
          },
          {
            text: 'Structure et cycle de vie',
            link: '/02-structure-et-cycle-de-vie'
          }
        ]
      },
      {
        text: 'Construire l’application',
        items: [
          { text: 'Routage', link: '/03-routage' },
          { text: 'Middlewares', link: '/04-middlewares' },
          {
            text: 'Contrôleurs, requêtes et réponses',
            link: '/05-controleurs-requetes-reponses'
          },
          { text: 'Validation', link: '/06-validation' },
          { text: 'ORM, entités et modèles', link: '/07-orm-entites-et-modeles' },
          { text: 'Vues et templates', link: '/08-vues-et-templates' }
        ]
      },
      {
        text: 'API et outillage',
        items: [
          { text: 'Authentification JWT', link: '/09-authentification-jwt' },
          { text: 'API REST', link: '/10-api-rest' },
          { text: 'Console CLI', link: '/11-console-cli' }
        ]
      },
      {
        text: 'Partie 2 — Astro',
        items: [
          {
            text: 'Le kit Astro : installation',
            link: '/14-kit-astro-installation'
          },
          { text: 'Inertia', link: '/15-inertia' },
          { text: 'DriftQL', link: '/16-driftql' },
          { text: 'tonka-router et Spark', link: '/17-tonka-router-et-spark' },
          {
            text: 'Correctifs et reproduction',
            link: '/18-kit-astro-correctifs'
          }
        ]
      },
      {
        text: 'Référence',
        items: [
          {
            text: 'Le projet de référence',
            link: '/12-projet-reference-taches'
          },
          {
            text: 'Défauts constatés et correctifs',
            link: '/13-defauts-constates-et-correctifs'
          }
        ]
      }
    ],
    search: {
      provider: 'local',
      options: {
        translations: {
          button: {
            buttonText: 'Rechercher',
            buttonAriaLabel: 'Rechercher dans la documentation'
          },
          modal: {
            displayDetails: 'Afficher le détail',
            resetButtonTitle: 'Effacer la recherche',
            backButtonTitle: 'Fermer',
            noResultsText: 'Aucun résultat pour',
            footer: {
              selectText: 'pour sélectionner',
              selectKeyAriaLabel: 'Entrée',
              navigateText: 'pour naviguer',
              navigateUpKeyAriaLabel: 'Flèche haut',
              navigateDownKeyAriaLabel: 'Flèche bas',
              closeText: 'pour fermer',
              closeKeyAriaLabel: 'Échap'
            }
          }
        }
      }
    },
    outline: {
      level: [2, 3],
      label: 'Sur cette page'
    },
    docFooter: {
      prev: 'Page précédente',
      next: 'Page suivante'
    },
    lastUpdated: {
      text: 'Dernière mise à jour',
      formatOptions: { dateStyle: 'long', timeStyle: 'short' }
    },
    darkModeSwitchLabel: 'Apparence',
    lightModeSwitchTitle: 'Passer au thème clair',
    darkModeSwitchTitle: 'Passer au thème sombre',
    sidebarMenuLabel: 'Menu',
    returnToTopLabel: 'Revenir en haut',
    skipToContentLabel: 'Aller au contenu',
    langMenuLabel: 'Changer de langue',
    externalLinkIcon: true,
    footer: {
      message:
        'Documentation vérifiée à l’exécution les 3 et 4 décembre 2026 · Tonka 3.4.3.<br>Réalisation : IDOHOU Moubarack A.',
      copyright: '© 2026 IDOHOU Moubarack A. — Publié sous licence MIT, comme Tonka.'
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/clicalmani/tonka' }
    ]
  }
})
