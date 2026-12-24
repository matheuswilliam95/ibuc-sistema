@inject('treasuryDownloads', 'App\Library\LibraryDownloads')
@if($linkedFiles->isNotEmpty())
    <ul class="treasury-files" aria-label="Arquivos vinculados">
        @foreach($linkedFiles as $linkedFile)
            @php($routeParameters = ['expense' => $expense->id, 'file' => $linkedFile->id])
            <li>
                <span>{{ strtoupper($linkedFile->extension) }} · {{ number_format($linkedFile->size_bytes / 1024, 0, ',', '.') }} KB</span>
                @if($linkedFile->extension !== 'xml')
                    <x-ui.button :href="$treasuryDownloads->url('treasury.documents.file', $routeParameters + ['preview' => 1], auth()->user(), $currentContext)"
                        variant="secondary" size="sm" target="_blank" rel="noopener" :aria-label="'Visualizar '.$linkedFile->downloadName().' em outra aba'">Visualizar</x-ui.button>
                @endif
                <x-ui.button :href="$treasuryDownloads->url('treasury.documents.file', $routeParameters, auth()->user(), $currentContext)"
                    variant="ghost" size="sm" :aria-label="'Baixar '.$linkedFile->downloadName()">Baixar</x-ui.button>
            </li>
        @endforeach
    </ul>
@endif
