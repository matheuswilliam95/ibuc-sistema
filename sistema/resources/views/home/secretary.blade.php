@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Secretaria · '.$unit->name)

@section('structure-actions')
    <x-ui.button :href="route('profiles.collaborators.show', ['assignment' => $binding->id, 'region' => $region->id])"
        variant="secondary" icon="user">Meu perfil</x-ui.button>
@endsection

@section('structure-content')
    <div class="secretary-dashboard">
        @foreach($secretarySections as $title => $cards)
            <section class="secretary-dashboard__section" aria-labelledby="secretary-section-{{ $loop->iteration }}">
                <h2 id="secretary-section-{{ $loop->iteration }}">{{ $title }}</h2>
                <div class="secretary-dashboard__grid">
                    @foreach($cards as $card)
                        <a class="secretary-card" href="{{ $card['url'] }}">
                            <span class="secretary-card__art">
                                <img src="{{ asset('brand/'.$card['image']) }}" alt="" decoding="async" loading="lazy">
                            </span>
                            <div class="secretary-card__body">
                                <div>
                                    <h3>{{ $card['title'] }}</h3>
                                    <p>{{ $card['description'] }}</p>
                                </div>
                                <span class="secretary-card__arrow"><x-ui.icon name="arrow-right" :size="16" /></span>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endforeach
        @if($deliveries !== null || $pendingAcknowledgements !== null)
            <div class="structure-records">
                @if($deliveries !== null)
                    @include('home.partials.deliveries')
                @endif
                @if($pendingAcknowledgements !== null)
                    @include('home.partials.acknowledgements')
                @endif
            </div>
        @endif
    </div>
@endsection
