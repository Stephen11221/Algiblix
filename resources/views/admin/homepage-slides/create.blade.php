<div>
    <!-- Be present above all else. - Naval Ravikant -->
</div>
@extends('admin.layout')

@section('title', 'Add a slide')
@section('breadcrumb', 'Homepage slides / Add')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">FEATURED CONTENT</span><h1>Add a slide<span>.</span></h1><p>Set the image and message for your new homepage slide.</p></div>
    </div>
    @include('admin.homepage-slides.form')
@endsection
