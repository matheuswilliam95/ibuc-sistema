@extends('layouts.account', ['title' => $title])

@php
    $illustration = asset('brand/entrada-estudo-biblico');
    $illustrationSrcset = "{$illustration}-480.avif 480w, {$illustration}-768.avif 768w, {$illustration}-1122.avif 1122w";
    $illustrationSizes = '(max-width: 486px) calc(100vw - 32px), (max-width: 800px) 454px, 640px';
    $illustrationPreview = base64_encode(file_get_contents(resource_path('images/entrada-estudo-biblico-previa.webp')));
@endphp

@push('account-head')
    <link rel="preload" as="image" type="image/avif" imagesrcset="{{ $illustrationSrcset }}"
        imagesizes="{{ $illustrationSizes }}" fetchpriority="high">
@endpush

@section('account-body-class', 'login-page')

@section('account-body')
    <main id="conteudo" class="login-layout" tabindex="-1">
        <div class="login-entry">
            <div class="login-brand">
                <img src="{{ asset('brand/ibuc-original.png') }}" width="101" height="60" alt="IBUC">
                <span>Instituto Bíblico<br>Único Caminho</span>
            </div>

            <article class="panel login-panel">
                <x-ui.form-header :title="$title" :description="$description" icon="lock" page-title />

                <div class="account-stack">
                    @include('accounts.feedback')
                    @yield('entry-content')
                </div>
            </article>

            @yield('entry-tools')
        </div>

        <aside class="login-story">
            <img class="login-story-preview" src="data:image/webp;base64,{{ $illustrationPreview }}" width="112" height="140" alt="">
            <picture>
                <source type="image/avif" srcset="{{ $illustrationSrcset }}" sizes="{{ $illustrationSizes }}">
                <img src="{{ $illustration }}.webp?v=2" width="1122" height="1402" alt="" decoding="async" fetchpriority="high">
            </picture>
            <div class="login-story-copy">
                <p class="login-story-title">Aprender a Bíblia, <span>crescer juntos.</span></p>
                <p>Ensino bíblico para crianças e adolescentes.</p>
            </div>
        </aside>
    </main>
@endsection
