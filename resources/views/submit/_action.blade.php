<a class="card rm-contribute-action" href="{{ url($path) }}">
    <div class="card-body">
        <i class="fa {{ $icon }} rm-contribute-icon" aria-hidden="true"></i>
        <div><h3 class="h6 mb-1">{{ $label }}</h3>@if($description)<p class="mb-0 text-muted">{{ $description }}</p>@endif</div>
        <i class="fa fa-chevron-right" aria-hidden="true"></i>
    </div>
</a>
