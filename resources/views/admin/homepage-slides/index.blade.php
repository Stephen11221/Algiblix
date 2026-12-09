<div>
    <!-- It always seems impossible until it is done. - Nelson Mandela -->
</div>
@extends('admin.layout')

@section('title', 'Homepage slides')
@section('breadcrumb', 'Homepage slides')

@section('content')
    <div class="admin-page-heading">
        <div><span class="admin-eyebrow">YOUR STOREFRONT, YOUR STORY</span><h1>Homepage slides<span>.</span></h1><p>Create and arrange the featured slides shown at the top of your storefront.</p></div>
        <a class="admin-button admin-button--dark" href="{{ route('admin.slides.create') }}">Add a slide <span>+</span></a>
    </div>
    <section class="admin-panel">
        @if ($slides->isEmpty())
            <div class="admin-empty"><strong>No homepage slides yet.</strong><p>Add a slide to introduce your store and current offers.</p><a class="admin-link" href="{{ route('admin.slides.create') }}">Add your first slide →</a></div>
        @else
            <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>SLIDE</th><th>BUTTON</th><th>STATUS</th><th>ORDER</th><th></th></tr></thead><tbody>
                @foreach ($slides as $slide)
                    <tr>
                        <td><div class="admin-product-cell">@if ($slide->image)<img src="{{ $slide->image }}" alt="" loading="lazy">@else<div class="admin-product-placeholder">✳</div>@endif<a class="admin-product-name" href="{{ route('admin.slides.edit', $slide) }}">{{ $slide->title }}</a></div></td>
                        <td>{{ $slide->button_text }}</td>
                        <td><span @class(['admin-status', 'admin-status--active' => $slide->is_active, 'admin-status--inactive' => ! $slide->is_active])>{{ $slide->is_active ? 'Live' : 'Hidden' }}</span></td>
                        <td>{{ $slide->sort_order }}</td>
                        <td><div class="admin-row-actions"><a href="{{ route('admin.slides.edit', $slide) }}">Edit</a><form method="POST" action="{{ route('admin.slides.destroy', $slide) }}" data-confirm="Delete this homepage slide? This can’t be undone.">@csrf @method('DELETE')<button type="submit">Delete</button></form></div></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            <div class="admin-pagination">{{ $slides->links() }}</div>
        @endif
    </section>
@endsection
