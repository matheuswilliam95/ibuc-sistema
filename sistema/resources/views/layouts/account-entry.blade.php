@extends('layouts.account', ['title' => $title])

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
            <img src="{{ asset('brand/entrada-estudo-biblico.webp') }}" width="1122" height="1402" alt="" decoding="async">
            <div class="login-story-copy">
                <p class="login-story-title">Aprender a Bíblia, <span>crescer juntos.</span></p>
                <p>Ensino bíblico para crianças e adolescentes.</p>
            </div>
        </aside>
    </main>
@endsection
