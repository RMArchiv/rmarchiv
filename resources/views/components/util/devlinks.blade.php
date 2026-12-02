@props(['developers', 'separator' => '::'])
@foreach ($developers as $dev)
    <a href="{{ url('developer', $dev->id) }}">{{ $dev->name }}</a>
    @unless($loop->last) {{ ' '.$separator.' ' }} @endunless
@endforeach
