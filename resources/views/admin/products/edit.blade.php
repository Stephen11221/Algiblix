@extends('admin.layout')

@section('title', 'Edit product')
@section('breadcrumb')
    <a href="{{ route('admin.products.index') }}">Products</a> / Edit product
@endsection

@section('content')
    <div class="admin-page-heading"><div><span class="admin-eyebrow">MAKE IT JUST RIGHT</span><h1>Edit product<span>.</span></h1><p>Update {{ $product->name }}.</p></div></div>
    @include('admin.products.form')
@endsection
