@extends('layouts.app')
@section('pagetitle', $isEdit ? __('app.edit') : __('app.add_faq'))
@section('content')
    <div class="container">
        @permission(('create-faq'))
            <x-common.page-heading :title="$isEdit ? __('faq.edit') : __('app.add_faq')" :eyebrow="__('app.faq')" icon="fa-circle-question">
                {!! $isEdit ? Breadcrumbs::render('faq-edit', $faqEntry) : Breadcrumbs::render('faq-add') !!}
            </x-common.page-heading>
            <x-common.form-errors />
            <form action="{{ $formAction }}" method="post" enctype="multipart/form-data">
                @csrf
                @include('faq._form', ['faqEntry' => $faqEntry, 'submitLabel' => $submitLabel])
            </form>
        @else
            @include('_partials.accessdenied')
        @endpermission
    </div>
@endsection
