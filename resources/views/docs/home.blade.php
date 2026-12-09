@extends('layouts.app')

@section('title', 'Documentation Tonka — manuel vérifié')

@section('content')
    <section class="hero">
        <div class="hero__glow" aria-hidden="true"></div>
        <img class="hero__logo" src="{{ asset('images/tonka-logo.png') }}" alt="Tonka — Code like a pro">
        <p class="hero__eyebrow">Framework PHP · documentation vérifiée</p>
        <h1 class="hero__title">Tonka, expliqué par l’exécution</h1>
        <p class="hero__lead">
            Manuel de référence en français pour Tonka 3.4.x : routage, middlewares, ORM, API REST, JWT, CLI,
            puis le kit Astro (Inertia, DriftQL, tonka-router, Spark). Chaque comportement décrit a été exécuté
            sur une application réelle.
        </p>
        <div class="hero__meta">
            <span>{{ count($navigation[0]['items']) + count($navigation[1]['items']) }} chapitres</span>
            <span>PHP 8.5.10</span>
            <span>MariaDB 10.4</span>
            <span>Vérifié les 3 et 4 décembre 2026</span>
            <span>Réalisation : IDOHOU Moubarack A.</span>
        </div>
        <div class="hero__actions">
            <a class="button button--brand" href="/01-installation-et-configuration">Commencer</a>
            <a class="button" href="/13-defauts-constates-et-correctifs">Défauts et correctifs</a>
        </div>
    </section>

    <article class="prose">
        {!! $rendered['html'] !!}
    </article>
@endsection
