<div>
    <!-- The whole future lies in uncertainty: live immediately. - Seneca -->
</div>
@extends('admin.layout')

@section('title', 'Edit slide')
@section('breadcrumb', 'Homepage slides / Edit')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">FEATURED CONTENT</span><h1>Edit slide<span>.</span></h1><p>Update the slide content, image, visibility, or display order.</p></div>
    </div>
    @include('admin.homepage-slides.form')
@endsection
