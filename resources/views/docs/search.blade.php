@extends('layouts.app')

@section('title', 'Recherche · Documentation Tonka')

@section('content')
    <article class="article">
        <p class="breadcrumb">Recherche</p>
        <h1 class="page-title">Rechercher dans le manuel</h1>

        <form class="search search--page" action="{{ route('search') }}" method="get" role="search">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $query }}" placeholder="Ex. middleware, DriftQL, JWT…" aria-label="Terme recherché" autofocus>
            <button class="button button--brand" type="submit">Rechercher</button>
        </form>

        @if (mb_strlen($query) < 2)
            <p class="search__hint">Saisissez au moins deux caractères. Raccourci : <kbd>/</kbd>.</p>
        @elseif (empty($results))
            <p class="search__hint">Aucun résultat pour « {{ $query }} ».</p>
        @else
            <p class="search__hint">{{ count($results) }} page(s) contiennent « {{ $query }} ».</p>

            <ul class="results">
                @foreach ($results as $result)
                    <li class="result">
                        <a class="result__title" href="/{{ $result['doc']['slug'] === 'README' ? '' : $result['doc']['slug'] }}">
                            {{ $result['doc']['title'] }}
                        </a>
                        @foreach ($result['hits'] as $hit)
                            <p class="result__hit">
                                <span class="result__heading">{{ $hit['heading'] }}</span>
                                <span class="result__line">{{ \Illuminate\Support\Str::limit($hit['line'], 190) }}</span>
                            </p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        @endif
    </article>
@endsection
