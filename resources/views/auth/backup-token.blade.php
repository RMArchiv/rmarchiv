@extends('errors.layout')
@section('title', __('backup_token.title'))
@section('kicker', __('navigation.account'))
@section('description', __('backup_token.description'))
@section('additional_styles')
    .rm-backup-form{display:grid;gap:.8rem;margin:1rem 0}
    .rm-backup-form button{justify-self:start;max-width:100%;white-space:normal;text-align:left}
    .rm-backup-value{font:1rem/1.6 monospace;overflow-wrap:anywhere;user-select:all;display:block;padding:.8rem;border:1px solid var(--rm-border);border-radius:var(--rm-radius)}
    .rm-backup-link{color:var(--rm-accent)}
@endsection
@section('actions')
    @if($stage === 'issued')
        <section id="backup-token-once">
            <p role="status">{{ __('backup_token.issued') }}</p>
            <p>{{ __('backup_token.once') }}</p>
            <code class="rm-backup-value" data-backup-token-once>{{ $issuedToken }}</code>
        </section>
        <script>
            window.addEventListener('pagehide',()=>{
                const secret=document.querySelector('[data-backup-token-once]');
                if(secret)secret.textContent='';
                const section=document.getElementById('backup-token-once');
                if(section)section.hidden=true;
            });
        </script>
        <p><a class="rm-error-action" href="{{ route('backup-token.show') }}">{{ __('backup_token.done') }}</a></p>
    @elseif($stage === 'status')
        <dl>
            <dt>{{ __('backup_token.status') }}</dt>
            <dd data-backup-token-status="{{ $active ? 'active' : 'absent' }}">{{ __('backup_token.'.($active ? 'active' : 'absent')) }}</dd>
            @foreach(['created'=>$created,'last_used'=>$lastUsed] as $key=>$value)
                <dt>{{ __('backup_token.'.$key) }}</dt>
                <dd data-backup-date="{{ $key }}">
                    @if($value)
                        @php($date=\Illuminate\Support\Carbon::parse($value)->locale(app()->getLocale()))
                        <time datetime="{{ $date->toIso8601String() }}">{{ $date->isoFormat('LLL') }}</time>
                    @else
                        {{ __('backup_token.never') }}
                    @endif
                </dd>
            @endforeach
        </dl>
        <form class="rm-backup-form" method="POST" action="{{ route('backup-token.rotate') }}" data-backup-rotate>
            @csrf
            @if($active)<p>{{ __('backup_token.rotation_warning') }}</p>@endif
            <button type="submit" class="rm-error-action">{{ __('backup_token.'.($active ? 'rotate' : 'create')) }}</button>
        </form>
        @if($active)
            <form class="rm-backup-form" method="POST" action="{{ route('backup-token.revoke') }}" data-backup-revoke>
                @csrf
                <button type="submit" class="rm-error-action">{{ __('backup_token.revoke') }}</button>
            </form>
        @endif
    @else
        <p role="alert">{{ __('backup_token.failed') }}</p>
    @endif
    <p><a class="rm-backup-link" href="{{ route('user-settings') }}">{{ __('backup_token.back') }}</a></p>
@endsection
