@extends('layouts.app')

@section('title', $doc['title'].' · Documentation Tonka')

@section('content')
    <div class="content-grid">
        <article class="article">
            <p class="breadcrumb">
                {{ $doc['part'] === 1 ? 'Partie 1 — Tonka' : 'Partie 2 — Astro' }}
                <span aria-hidden="true">/</span>
                Chapitre {{ $doc['number'] }}
            </p>

            <h1 class="page-title">{{ $doc['title'] }}</h1>

            <div class="prose">
                {!! $rendered['html'] !!}
            </div>

            <nav class="pager" aria-label="Navigation entre chapitres">
                @php
                    $label = fn (?array $item) => $item === null ? null : ($item['slug'] === 'README' ? 'Introduction' : $item['title']);
                @endphp

                @if ($neighbours['previous'])
                    <a class="pager__link pager__link--prev" href="{{ $neighbours['previous']['slug'] === 'README' ? route('home') : '/'.$neighbours['previous']['slug'] }}">
                        <span>Précédent</span>
                        <strong>{{ $label($neighbours['previous']) }}</strong>
                    </a>
                @else
                    <span></span>
                @endif

                @if ($neighbours['next'])
                    <a class="pager__link pager__link--next" href="{{ $neighbours['next']['slug'] === 'README' ? route('home') : '/'.$neighbours['next']['slug'] }}">
                        <span>Suivant</span>
                        <strong>{{ $label($neighbours['next']) }}</strong>
                    </a>
                @endif
            </nav>
        </article>

        @if (! empty($rendered['toc']))
            <aside class="toc" aria-label="Sur cette page">
                <p class="toc__label">Sur cette page</p>
                <ul>
                    @foreach ($rendered['toc'] as $entry)
                        <li class="toc__item toc__item--h{{ $entry['level'] }}">
                            <a href="#{{ $entry['id'] }}">{{ $entry['text'] }}</a>
                        </li>
                    @endforeach
                </ul>
            </aside>
        @endif
    </div>
@endsection
