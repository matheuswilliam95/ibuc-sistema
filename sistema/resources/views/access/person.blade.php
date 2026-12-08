@extends('layouts.structure')
@section('structure-description', 'Informações básicas permitidas pelo contexto selecionado.')
@section('structure-content')
<article class="panel"><x-ui.form-header :title="$person->name" eyebrow="ACOMPANHAMENTO" icon="user" /><p>Esta etapa demonstra o controle de acesso. Atividades, matrícula e a ficha completa serão implementadas nas entregas correspondentes.</p></article>
@endsection
