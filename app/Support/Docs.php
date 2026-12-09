<?php

namespace App\Support;

use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;

class Docs
{
    private ?array $docs = null;

    private MarkdownConverter $converter;

    public function __construct()
    {
        $environment = new Environment([
            'html_input' => 'allow',
            'allow_unsafe_links' => false,
        ]);

        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new TableExtension());
        $environment->addExtension(new StrikethroughExtension());
        $environment->addExtension(new AutolinkExtension());

        $this->converter = new MarkdownConverter($environment);
    }

    public function all(): array
    {
        if ($this->docs !== null) {
            return $this->docs;
        }

        $path = config('docs.path');
        $files = glob($path.'/*.md') ?: [];
        sort($files, SORT_NATURAL);

        $docs = [];

        foreach ($files as $file) {
            $name = basename($file, '.md');
            $raw = (string) file_get_contents($file);

            if (! preg_match('/^#\s+(.+)$/m', $raw, $match)) {
                continue;
            }

            $number = preg_match('/^(\d{2})/', $name, $n) ? (int) $n[1] : null;

            $docs[] = [
                'slug' => $name,
                'title' => trim(strip_tags($match[1])),
                'number' => $number,
                'part' => $number === null ? 0 : ($number <= 13 ? 1 : 2),
                'raw' => $raw,
            ];
        }

        return $this->docs = $docs;
    }

    public function chapters(): array
    {
        return array_values(array_filter($this->all(), fn (array $doc) => $doc['number'] !== null));
    }

    public function find(string $slug): ?array
    {
        foreach ($this->all() as $doc) {
            if ($doc['slug'] === $slug) {
                return $doc;
            }
        }

        return null;
    }

    public function home(): ?array
    {
        return $this->find('README');
    }

    public function navigation(): array
    {
        $groups = [
            1 => ['label' => 'Partie 1 — Tonka', 'items' => []],
            2 => ['label' => 'Partie 2 — Astro', 'items' => []],
        ];

        foreach ($this->chapters() as $doc) {
            $groups[$doc['part']]['items'][] = $doc;
        }

        return array_values($groups);
    }

    public function neighbours(string $slug): array
    {
        $chain = array_merge(
            [$this->home()],
            $this->chapters()
        );

        foreach ($chain as $index => $doc) {
            if ($doc && $doc['slug'] === $slug) {
                return [
                    'previous' => $chain[$index - 1] ?? null,
                    'next' => $chain[$index + 1] ?? null,
                ];
            }
        }

        return ['previous' => null, 'next' => null];
    }

    public function render(array $doc, bool $home = false): array
    {
        $markdown = $doc['raw'];
        $markdown = preg_replace('/^#\s+.+$(\r?\n)?/m', '', $markdown, 1) ?? $markdown;

        if ($home) {
            $markdown = preg_replace('/^(>\s*.+(\r?\n>?\s*)*\r?\n)+/', '', $markdown, 1) ?? $markdown;
            $markdown = preg_replace('/^\s*---\s*$/m', '', $markdown, 1) ?? $markdown;
        }

        $html = (string) $this->converter->convert($markdown);

        $html = preg_replace_callback(
            '/href="([^":]+?)\.md"/',
            static fn (array $m) => 'href="'.($m[1] === 'README' ? '/' : '/'.$m[1]).'"',
            $html
        ) ?? $html;

        [$html, $toc] = $this->anchorHeadings($html);

        return ['html' => $html, 'toc' => $toc];
    }

    private function anchorHeadings(string $html): array
    {
        $toc = [];
        $seen = [];

        $html = preg_replace_callback(
            '/<h([23])>(.*?)<\/h\1>/s',
            function (array $match) use (&$toc, &$seen) {
                $text = trim(strip_tags($match[2]));
                $id = Str::slug($text) ?: 'section';

                if (isset($seen[$id])) {
                    $seen[$id]++;
                    $id .= '-'.$seen[$id];
                } else {
                    $seen[$id] = 1;
                }

                $toc[] = ['level' => (int) $match[1], 'text' => $text, 'id' => $id];

                return '<h'.$match[1].' id="'.$id.'">'.$match[2].'</h'.$match[1].'>';
            },
            $html
        ) ?? $html;

        return [$html, $toc];
    }

    public function search(string $query): array
    {
        $query = trim($query);

        if (mb_strlen($query) < 2) {
            return [];
        }

        $needle = mb_strtolower($query);
        $results = [];

        foreach ($this->all() as $doc) {
            $hits = [];
            $heading = null;
            $fence = false;

            foreach (preg_split('/\r?\n/', $doc['raw']) as $line) {
                if (preg_match('/^\s*```/', $line)) {
                    $fence = ! $fence;
                    continue;
                }

                if ($fence) {
                    continue;
                }

                if (preg_match('/^#{1,4}\s+(.+)$/', $line, $m)) {
                    $heading = trim($m[1]);
                }

                if ($heading !== null && mb_stripos($line, $query) !== false && ! str_starts_with(ltrim($line), '#')) {
                    $hits[] = ['heading' => $heading, 'line' => trim($line)];
                }

                if (count($hits) >= 3) {
                    break;
                }
            }

            $titleHit = mb_stripos($doc['title'], $query) !== false;

            if ($titleHit || $hits) {
                $results[] = [
                    'doc' => $doc,
                    'titleHit' => $titleHit,
                    'hits' => $hits,
                ];
            }
        }

        usort($results, fn (array $a, array $b) => $b['titleHit'] <=> $a['titleHit']);

        return $results;
    }
}
