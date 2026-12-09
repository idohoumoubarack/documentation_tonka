@extends('layouts.app')

@section('title', 'Page introuvable · Documentation Tonka')

@section('content')
    <article class="article">
        <p class="breadcrumb">Erreur 404</p>
        <h1 class="page-title">Page introuvable</h1>
        <p>La page demandée n’existe pas ou a été déplacée.</p>
        <p><a class="button button--brand" href="{{ route('home') }}">Retour à la documentation</a></p>
    </article>
@endsection
