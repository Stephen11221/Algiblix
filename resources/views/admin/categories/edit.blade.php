@extends('admin.layout')

@section('title', 'Edit category')
@section('breadcrumb')<a href="{{ route('admin.categories.index') }}">Categories</a> / Edit category@endsection

@section('content')
    <div class="admin-page-heading"><div><span class="admin-eyebrow">KEEP IT TIDY</span><h1>Edit category<span>.</span></h1><p>Update {{ $category->name }}.</p></div></div>
    @include('admin.categories.form')
@endsection
