@extends('layouts.app')
@section('pagetitle', trans('app.faq'))
@section('content')
    <div class="container">
        <x-common.page-heading :title="__('app.faq')" icon="fa-circle-question" :eyebrow="__('faq.community')">
            {!! Breadcrumbs::render('faq') !!}
            @permission(('create-faq'))
                <x-slot:actions>
                    <a href="{{ url('faq/create') }}" class="btn btn-primary">{{ __('app.add_faq') }}</a>
                </x-slot:actions>
            @endpermission
        </x-common.page-heading>
        <div class="rm-faq-sections">
            @forelse($faq as $catTitle => $entries)
                <section class="card rm-faq-category" aria-labelledby="rm-faq-category-{{ $loop->index }}">
                    <h2 class="card-header h5 mb-0" id="rm-faq-category-{{ $loop->index }}">{{ $catTitle }}</h2>
                    <div class="card-body">
                        @foreach($entries as $f)
                            <div class="rm-faq-item">
                                <details id="question{{ $f->id }}">
                                    <summary>{{ $f->title }}</summary>
                                    <div class="rm-editorial-prose rm-faq-answer">
                                        {!! \App\Helpers\InlineBoxHelper::markdownHtml($f->desc_md, $f->desc_html) !!}
                                    </div>
                                </details>
                                @permission(('create-faq'))
                                    <a href="{{ route('faq.edit', $f->id) }}" class="btn btn-sm btn-outline-secondary rm-faq-edit">
                                        {{ __('app.edit') }}<span class="visually-hidden">: {{ $f->title }}</span>
                                    </a>
                                @endpermission
                            </div>
                        @endforeach
                    </div>
                </section>
            @empty
                <x-common.state state="empty" :title="__('faq.empty')" />
            @endforelse
        </div>
    </div>
@endsection
