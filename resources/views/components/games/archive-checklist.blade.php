@props(['gaps'])

<section id="game-archive-checklist" class="rm-detail-section" aria-labelledby="rm-archive-checklist-heading" tabindex="-1">
    <div class="card mt-4">
        <h2 class="card-header h5 mb-0" id="rm-archive-checklist-heading">{{ __('contribute.checklist_title') }}</h2>
        <div class="card-body">
            <p class="text-muted">{{ __('contribute.checklist_help') }}</p>
            <ul class="list-group list-group-flush mb-3">
                @foreach(\App\Support\ArchiveMetadataGaps::KINDS as $kind)
                    @php($missing = in_array($kind, $gaps, true))
                    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 px-0" data-checklist-kind="{{ $kind }}" data-checklist-state="{{ $missing ? 'missing' : 'recorded' }}">
                        <span>{{ __('contribute.checklist_'.$kind) }}</span>
                        <span class="fw-semibold"><i class="fa {{ $missing ? 'fa-exclamation-circle' : 'fa-check' }}" aria-hidden="true"></i> {{ __('contribute.checklist_'.($missing ? 'missing' : 'recorded')) }}</span>
                    </li>
                @endforeach
            </ul>
            <a class="btn btn-secondary" href="{{ route('missing.index') }}">{{ __('contribute.all_gaps') }}</a>
        </div>
    </div>
</section>
