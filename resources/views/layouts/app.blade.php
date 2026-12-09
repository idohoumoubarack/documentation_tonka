<!DOCTYPE html>
<html lang="fr" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Manuel de référence Tonka, en français, vérifié à l'exécution.">
    <title>@yield('title', 'Documentation Tonka')</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('assets/docs.css') }}?v=1">
    <script>
        (function () {
            var theme = localStorage.getItem('tonka-theme');
            if (! theme) {
                theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>
</head>
<body>
<header class="topbar">
    <div class="topbar__inner">
        <button class="icon-button topbar__menu" id="menu-toggle" type="button" aria-label="Ouvrir le sommaire" aria-expanded="false">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
        </button>

        <a class="brand" href="{{ route('home') }}">
            <img class="brand__logo brand__logo--light" src="{{ asset('images/tonka-logo.png') }}" alt="Tonka — Code like a pro">
            <img class="brand__logo brand__logo--dark" src="{{ asset('images/tonka-logo-dark.png') }}" alt="Tonka — Code like a pro">
            <span class="brand__tag">docs</span>
        </a>

        <nav class="topnav" aria-label="Navigation principale">
            <a href="{{ route('home') }}">Manuel</a>
            <a href="/13-defauts-constates-et-correctifs">Défauts et correctifs</a>
            <a href="https://github.com/idohoumoubarack/documentation_tonka" target="_blank" rel="noopener">GitHub</a>
        </nav>

        <form class="search" action="{{ route('search') }}" method="get" role="search">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Rechercher dans le manuel…" aria-label="Rechercher dans le manuel" autocomplete="off">
            <kbd>/</kbd>
        </form>

        <button class="icon-button" id="theme-toggle" type="button" aria-label="Changer de thème">
            <svg class="theme-icon theme-icon--sun" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
            <svg class="theme-icon theme-icon--moon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>
        </button>
    </div>
</header>

<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Sommaire">
        <nav>
            <a class="sidebar__home {{ request()->routeIs('home') ? 'is-active' : '' }}" href="{{ route('home') }}">
                Introduction
            </a>

            @foreach ($navigation as $group)
                @if (! empty($group['items']))
                    <p class="sidebar__label">{{ $group['label'] }}</p>
                    <ul class="sidebar__list">
                        @foreach ($group['items'] as $item)
                            <li>
                                <a class="{{ request()->is($item['slug']) ? 'is-active' : '' }}" href="/{{ $item['slug'] }}">
                                    {{ $item['title'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
        </nav>

        <p class="sidebar__signature">Réalisation : <strong>IDOHOU Moubarack A.</strong></p>
    </aside>

    <main class="main">
        @yield('content')
    </main>
</div>

<footer class="footer">
    <p>Documentation vérifiée à l’exécution les 3 et 4 décembre 2026 · Tonka 3.4.3.<br>
        Réalisation : <strong>IDOHOU Moubarack A.</strong></p>
    <p>© 2026 IDOHOU Moubarack A. — Publié sous licence MIT, comme Tonka.</p>
</footer>

<script src="https://cdnjs.cloudflare.com/ajax/libs/highlight.js/11.9.0/highlight.min.js" defer></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var root = document.documentElement;
        var toggle = document.getElementById('theme-toggle');

        toggle.addEventListener('click', function () {
            var next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            localStorage.setItem('tonka-theme', next);
        });

        var menu = document.getElementById('menu-toggle');
        var sidebar = document.getElementById('sidebar');

        menu.addEventListener('click', function () {
            var open = sidebar.classList.toggle('is-open');
            menu.setAttribute('aria-expanded', open ? 'true' : 'false');
        });

        var searchInput = document.querySelector('.search input');

        document.addEventListener('keydown', function (event) {
            if (event.key === '/' && document.activeElement !== searchInput && ! /INPUT|TEXTAREA/.test(document.activeElement.tagName)) {
                event.preventDefault();
                searchInput.focus();
            }
        });

        if (window.hljs) {
            document.querySelectorAll('pre code').forEach(function (block) {
                window.hljs.highlightElement(block);

                var button = document.createElement('button');
                button.className = 'copy-button';
                button.type = 'button';
                button.textContent = 'Copier';
                button.addEventListener('click', function () {
                    navigator.clipboard.writeText(block.innerText).then(function () {
                        button.textContent = 'Copié';
                        setTimeout(function () { button.textContent = 'Copier'; }, 1500);
                    });
                });
                block.parentElement.appendChild(button);
            });
        }
    });
</script>
</body>
</html>
