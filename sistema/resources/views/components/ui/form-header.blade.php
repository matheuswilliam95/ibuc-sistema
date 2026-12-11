@props(['title', 'eyebrow' => null, 'icon' => null, 'pageTitle' => false, 'description' => null])
<header {{ $attributes->class(['panel-heading', 'form-heading']) }}>
    <div>
        @if($eyebrow)<span class="eyebrow">{{ $eyebrow }}</span>@endif
        @if($pageTitle)
            <h1>{{ $title }}</h1>
        @else
            <h3>{{ $title }}</h3>
        @endif
        @if($description)<p>{{ $description }}</p>@endif
    </div>
    @if($icon)<x-ui.icon :name="$icon" :size="20" />@endif
    {{ $slot }}
</header>
