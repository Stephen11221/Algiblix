@if ($matches === [])
    <div class="admin-empty"><strong>No possible duplicate categories found.</strong></div>
@else
    <div class="admin-table-wrap">
        <table class="admin-table">
            <thead><tr><th>Category</th><th>Possible duplicate</th><th>Action</th></tr></thead>
            <tbody>
                @foreach ($matches as [$first, $second])
                    @php($recommended = \App\Models\Category::preferredForMerge($first, $second))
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
                        <td><a class="admin-button admin-button--light" href="{{ route('admin.categories.merge.confirm', ['first' => $first, 'second' => $second]) }}">Merge</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
