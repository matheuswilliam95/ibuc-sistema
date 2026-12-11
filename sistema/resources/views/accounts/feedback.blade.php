@if(session('status'))
    <div role="status"><x-ui.alert tone="info" title="Orientação">{{ session('status') }}</x-ui.alert></div>
@endif
@if($errors->any())
    <div role="alert" tabindex="-1" data-error-summary><x-ui.alert tone="danger" title="Confira as informações">{{ $errors->first() }}</x-ui.alert></div>
@endif
