import { mkdir, readdir, readFile, rm, writeFile } from 'node:fs/promises'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = dirname(fileURLToPath(import.meta.url))
const source = resolve(root, '../documentation')
const target = resolve(root, 'src')

const hero = `<div class="doc-hero">
  <div class="doc-hero__logo doc-hero__logo--light" role="img" aria-label="Tonka — Code like a pro"></div>
  <div class="doc-hero__logo doc-hero__logo--dark" role="img" aria-label="Tonka — Code like a pro"></div>
  <p class="doc-hero__eyebrow">Framework PHP · documentation vérifiée</p>
  <h1 class="doc-hero__title">Tonka, expliqué par l’exécution</h1>
  <p class="doc-hero__lead">Manuel de référence en français pour Tonka 3.4.x : routage, middlewares, ORM, API REST, JWT, CLI, puis le kit Astro (Inertia, DriftQL, tonka-router, Spark). Chaque comportement décrit a été exécuté sur une application réelle.</p>
  <div class="doc-hero__meta">
    <span>18 chapitres</span>
    <span>PHP 8.5.10</span>
    <span>MariaDB 10.4</span>
    <span>Vérifié les 3 et 4 décembre 2026</span>
    <span>Réalisation : IDOHOU Moubarack A.</span>
  </div>
  <div class="doc-hero__actions">
    <a class="doc-hero__button doc-hero__button--brand" href="/01-installation-et-configuration.html">Commencer</a>
    <a class="doc-hero__button" href="/13-defauts-constates-et-correctifs.html">Défauts et correctifs</a>
  </div>
</div>

---
`

const escapeHtml = (value) =>
  value
    .replaceAll('&', '&amp;')
    .replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;')
    .replaceAll('"', '&quot;')

// VitePress compile les {{ … }} même dans les spans `code` inline.
// On les rend en HTML avec v-pre pour conserver les exemples Twig littéralement.
function protectInlineCode(markdown) {
  let inFence = false

  return markdown
    .split('\n')
    .map((line) => {
      if (/^\s*```/.test(line)) {
        inFence = !inFence
        return line
      }

      if (inFence) return line

      return line.replace(/`([^`\n]+)`/g, (match, code) => {
        if (!/[{}]/.test(code)) return match
        return `<code v-pre>${escapeHtml(code)}</code>`
      })
    })
    .join('\n')
}


await rm(target, { recursive: true, force: true })
await mkdir(target, { recursive: true })

const files = (await readdir(source))
  .filter((file) => file.endsWith('.md'))
  .sort((a, b) => a.localeCompare(b, 'fr'))

for (const file of files) {
  const raw = await readFile(join(source, file), 'utf8')
  let content = raw.replaceAll('README.md', 'index.md')

  if (file === 'README.md') {
    // Le README devient la page d'accueil : on remplace son en-tête par un hero.
    const separator = content.indexOf('\n---\n')
    if (separator !== -1) content = content.slice(separator + 5)
    content = hero + content
  }

  const output = file === 'README.md' ? 'index.md' : file
  content = protectInlineCode(content)
  await writeFile(join(target, output), content, 'utf8')
  console.log(`sync ${file} -> src/${output}`)
}

console.log(`${files.length} pages synchronisées.`)

await writeFile(
  join(target, '404.md'),
  `# Page introuvable

La page demandée n’existe pas ou a été déplacée.

[Retour à la documentation](/)
`,
  'utf8'
)
