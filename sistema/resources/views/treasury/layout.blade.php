@extends('layouts.structure', ['showRegionalSelection' => false])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-content')
    <nav class="treasury-nav" aria-label="Seções da Tesouraria">
        @foreach([
            'overview' => ['treasury.overview', 'Resumo'],
            'expenses' => ['treasury.expenses.index', 'Despesas'],
            'review' => ['treasury.documents.queue', 'Conferir documentos'],
            'suppliers' => ['treasury.suppliers.index', 'Fornecedores'],
            'report' => ['treasury.report', 'Prestação de contas'],
            'settings' => ['treasury.settings.index', 'Configurações'],
        ] as $key => [$name, $label])
            <a href="{{ route($name) }}" @if($treasuryTab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    @yield('treasury-content')
@endsection
