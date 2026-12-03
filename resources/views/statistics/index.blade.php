@extends('layouts.app')
@section('pagetitle', __('app.statistics.title'))
@section('content')
@vite('resources/assets/js/chart.js')
@php
    $yearRows = $releasesYear[1];
    $kelvenRows = collect($releasesYearKelven)->map(fn ($row) => [$row->year, $row->count])->all();
    $makerRows = collect($makerReleases[0])->map(fn ($name,$i) => [$name,$makerReleases[1][$i]])->all();
    $timelineRows = collect($makerPerYear)->flatMap(fn ($series) => $series->map(fn ($row) => [$row->year,$row->title,$row->count]))->all();
    $charts = [
        ['id'=>'releasePerYear','title'=>__('app.releases_per_year'),'type'=>'line','rows'=>$yearRows,'headers'=>[__('app.release_date'),__('app.amount')]],
        ['id'=>'releasePerYearKelven','title'=>__('stats_ui.developer_releases',['name'=>$kelvenDeveloper?->name ?? __('stats_ui.historical_developer')]),'type'=>'line','rows'=>$kelvenRows,'headers'=>[__('app.release_date'),__('app.amount')]],
        ['id'=>'releasesPerMaker','title'=>__('stats_ui.games_by_maker'),'type'=>'pie','rows'=>$makerRows,'headers'=>[__('app.maker'),__('app.amount')]],
        ['id'=>'makerTimeline','title'=>__('stats_ui.maker_timeline'),'type'=>'line','rows'=>$timelineRows,'headers'=>[__('app.release_date'),__('app.maker'),__('app.amount')]],
    ];
@endphp
<div class="container">
    <x-common.page-heading :title="__('app.statistics.title')" :eyebrow="__('home.archive')" :description="__('visibility.public_stats')" icon="fa-chart-column">
        {!! Breadcrumbs::render('statistics') !!}
    </x-common.page-heading>
    <div class="row g-3 mb-3">
        @foreach([['app.amount',\Illuminate\Support\Number::format($files['sum']['count'],locale:app()->getLocale())],['app.total_file_size',\App\Helpers\MiscHelper::getReadableBytes($files['sum']['size'])],['stats_ui.release_count',\Illuminate\Support\Number::format(array_sum(array_column($yearRows,1)),locale:app()->getLocale())]] as [$label,$value])
            <div class="col-12 col-sm-4"><div class="card card-body h-100">
                <p class="text-muted mb-1">{{ __($label) }}</p>
                <p class="h3 mb-0 text-break">{{ $value }}</p>
            </div></div>
        @endforeach
    </div>
    <section class="card card-body mb-3" aria-labelledby="rm-file-stats-heading">
        <h2 class="h5" id="rm-file-stats-heading">{{ __('app.filestats') }}</h2>
        <table class="table table-sm rm-file-stats mb-0" style="table-layout:fixed;overflow-wrap:anywhere">
            <thead><tr>@foreach(['app.filecategory','app.amount','app.total_file_size','app.avg_file_size'] as $label)<th scope="col">{{ __($label) }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach(['games'=>'app.gamefiles','screens'=>'app.screenshots','resources'=>'app.resources','attach'=>'app.attachments','logos'=>'app.logos'] as $key=>$label)
                    <tr><th scope="row">{{ __($label) }}</th><td>{{ \Illuminate\Support\Number::format($files[$key]['count'],locale:app()->getLocale()) }}</td><td>{{ \App\Helpers\MiscHelper::getReadableBytes($files[$key]['size']) }}</td><td>{{ \App\Helpers\MiscHelper::getReadableBytes($files[$key]['count'] ? $files[$key]['size']/$files[$key]['count'] : 0) }}</td></tr>
                @endforeach
            </tbody>
            <tfoot><tr class="fw-bold"><th scope="row">{{ __('app.total') }}</th><td>{{ \Illuminate\Support\Number::format($files['sum']['count'],locale:app()->getLocale()) }}</td><td>{{ \App\Helpers\MiscHelper::getReadableBytes($files['sum']['size']) }}</td><td>{{ \App\Helpers\MiscHelper::getReadableBytes($files['sum']['count'] ? $files['sum']['size']/$files['sum']['count'] : 0) }}</td></tr></tfoot>
        </table>
    </section>
    <div class="row g-3">
        @foreach($charts as $chart)
            <div class="{{ $chart['id']==='makerTimeline' ? 'col-12' : 'col-12 col-lg-6' }}">
                <section class="card card-body h-100" aria-labelledby="{{ $chart['id'] }}-heading" data-stat-section>
                    <h2 class="h5" id="{{ $chart['id'] }}-heading">{{ $chart['title'] }}</h2>
                    @if($chart['id']==='releasePerYearKelven' && $kelvenDeveloper)
                        <p><a href="{{ action('DeveloperController@show',$kelvenDeveloper->id) }}">{{ $kelvenDeveloper->name }}</a></p>
                    @endif
                    @if(count($chart['rows']))
                        <div class="rm-chart-frame {{ $chart['id']==='makerTimeline' ? 'rm-chart-wide' : '' }}" data-stat-chart hidden><canvas id="{{ $chart['id'] }}" aria-hidden="true"></canvas></div>
                        <details class="mt-2" data-stat-data open>
                            <summary>{{ __('stats_ui.show_data') }}</summary>
                            <table class="table table-sm mt-2 mb-0" style="table-layout:fixed;overflow-wrap:anywhere" aria-labelledby="{{ $chart['id'] }}-heading">
                                <thead><tr>@foreach($chart['headers'] as $label)<th scope="col">{{ $label }}</th>@endforeach</tr></thead>
                                <tbody>@foreach($chart['rows'] as $row)<tr>@foreach($row as $i=>$value)@if($i===0)<th scope="row">{{ $value }}</th>@else<td>{{ $value }}</td>@endif @endforeach</tr>@endforeach</tbody>
                            </table>
                        </details>
                    @else
                        <x-common.state state="empty" :title="__('stats_ui.no_data')" />
                    @endif
                </section>
            </div>
        @endforeach
    </div>
</div>
<script type="module">
window.addEventListener('load', () => {
    if (!window.Chart) return;
    const palette=['#70a6e2','#ffd36b','#81c69b','#bf99e4','#e89d77','#7ac7d3','#cbcb88','#e38cac'];
    const charts=[];
    const theme=()=>getComputedStyle(document.documentElement);
    const color=(name)=>theme().getPropertyValue(name).trim();
    const updateTheme=()=>{
        for(const chart of charts){
            chart.options.color=color('--rm-fg');
            chart.options.plugins.legend.labels.color=color('--rm-fg');
            for(const scale of Object.values(chart.options.scales||{})){
                scale.ticks.color=color('--rm-fg');
                scale.grid.color=color('--rm-border');
            }
            chart.update('none');
        }
    };
    const makeChart=(id,type,labels,datasets)=>{
        const canvas=document.getElementById(id);
        if(!canvas) return;
        const frame=canvas.closest('[data-stat-chart]');
        frame.hidden=false;
        try {
            const chart=new window.Chart(canvas,{type,data:{labels,datasets},options:{
                responsive:true,maintainAspectRatio:false,animation:false,color:color('--rm-fg'),
                plugins:{legend:{display:type==='pie'||datasets.length>1,position:'bottom',labels:{color:color('--rm-fg')}}},
                ...(type==='line'?{scales:{x:{ticks:{color:color('--rm-fg')},grid:{color:color('--rm-border')}},y:{beginAtZero:true,ticks:{color:color('--rm-fg'),precision:0},grid:{color:color('--rm-border')}}}}:{})
            }});
            charts.push(chart);
            frame.parentElement.querySelector('[data-stat-data]').open=false;
        }catch(error){frame.hidden=true;}
    };
    const series=(rows,label)=>[{label,data:rows.map(r=>r[1]),borderColor:palette[0],backgroundColor:palette[0]+'50',fill:true}];
    const years={{ \Illuminate\Support\Js::from($yearRows) }};
    const developer={{ \Illuminate\Support\Js::from($kelvenRows) }};
    const makers={{ \Illuminate\Support\Js::from($makerRows) }};
    makeChart('releasePerYear','line',years.map(r=>r[0]),series(years,{{ \Illuminate\Support\Js::from(__('app.releases_per_year')) }}));
    makeChart('releasePerYearKelven','line',developer.map(r=>r[0]),series(developer,{{ \Illuminate\Support\Js::from(__('stats_ui.release_count')) }}));
    makeChart('releasesPerMaker','pie',makers.map(r=>r[0]),[{data:makers.map(r=>r[1]),backgroundColor:makers.map((_,i)=>palette[i%palette.length]),borderWidth:0}]);
    const timeline={{ \Illuminate\Support\Js::from(collect($makerPerYear)->filter(fn ($rows)=>$rows->isNotEmpty())->values()->map(fn ($rows)=>['label'=>$rows->first()->title,'data'=>$rows->pluck('count')->all()])->all()) }};
    makeChart('makerTimeline','line',years.map(r=>r[0]),timeline.map((row,i)=>({...row,borderColor:palette[i%palette.length],backgroundColor:palette[i%palette.length]+'30',fill:false})));
    new MutationObserver(updateTheme).observe(document.documentElement,{attributes:true,attributeFilter:['data-rm-theme']});
});
</script>
@endsection
