@extends('admin.layout')

@section('title', 'Add product')
@section('breadcrumb')
    <a href="{{ route('admin.products.index') }}">Products</a> / Add product
@endsection

@section('content')
    <div class="admin-page-heading"><div><span class="admin-eyebrow">GROW YOUR CATALOGUE</span><h1>Add a product<span>.</span></h1><p>Add the details and we’ll take it from here.</p></div></div>
    @include('admin.products.form')
@endsection
