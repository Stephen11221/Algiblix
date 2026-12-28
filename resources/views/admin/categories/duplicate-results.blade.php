@if ($matches === [])
    <div class="admin-empty"><strong>No possible duplicate categories found.</strong></div>
@else
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Category</th><th>Possible duplicate</th></tr></thead>
            <tbody>
                @foreach ($matches as [$first, $second])
                    @php
                        $firstHasImage = (bool) $first->image;
                        $secondHasImage = (bool) $second->image;
                        $recommended = $firstHasImage !== $secondHasImage
                            ? ($firstHasImage ? $first->id : $second->id)
                            : ($first->products_count === $second->products_count ? null : ($first->products_count > $second->products_count ? $first->id : $second->id));
                    @endphp
                    <tr>
                        @foreach ([$first, $second] as $category)
                            <td>
                                <a class="admin-product-name" href="{{ route('admin.categories.edit', $category) }}">{{ $category->name }}</a>
                                <div>{{ number_format($category->products_count) }} {{ Str::plural('product', $category->products_count) }} · {{ $category->image ? 'Has image' : 'No image' }} · {{ $category->is_active ? 'Live' : 'Hidden' }}</div>
                                @if ($category->id === $recommended)
                                    <strong>Suggested to keep</strong>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
