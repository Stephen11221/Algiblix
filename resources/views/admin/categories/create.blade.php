@extends('admin.layout')

@section('title', 'Add category')
@section('breadcrumb')<a href="{{ route('admin.categories.index') }}">Categories</a> / Add category@endsection

@section('content')
    <div class="admin-page-heading"><div><span class="admin-eyebrow">MAKE ROOM FOR SOMETHING GOOD</span><h1>Add a category<span>.</span></h1><p>Create a new home for your products.</p></div></div>
    @include('admin.categories.form')
@endsection
