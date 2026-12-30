<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('admin.categories.index', [
            'categories' => Category::query()->withCount('products')->orderBy('sort_order')->orderBy('name')->paginate(12),
        ]);
    }

    public function withoutImages(): View
    {
        $categories = Category::query()
            ->where(fn ($query) => $query->whereNull('image_path')->orWhere('image_path', ''))
            ->where(fn ($query) => $query->whereNull('image_url')->orWhere('image_url', ''))
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(12);

        return view('admin.categories.without-images', compact('categories'));
    }

    public function duplicates(Request $request): View
    {
        $categories = Category::query()->withCount('products')->orderBy('name')->get();
        $matches = [];
        $words = $categories->map(fn (Category $category): array => $this->categoryNameWords($category->name));

        foreach ($categories as $index => $first) {
            foreach ($categories->slice($index + 1) as $secondIndex => $second) {
                if ($this->categoryNamesMayMatch($words[$index], $words[$secondIndex])) {
                    $matches[] = [$first, $second];
                }
            }
        }

        if ($request->query('results') === '1') {
            return view('admin.categories.duplicate-results', compact('matches'));
        }

        return view('admin.categories.duplicates', compact('matches'));
    }

    public function confirmMerge(Category $first, Category $second): View|RedirectResponse
    {
        if ($first->is($second)) {
            return redirect()->route('admin.categories.duplicates')->with('error', 'Choose two different categories to merge.');
        }

        $first->loadCount('products');
        $second->loadCount('products');

        return view('admin.categories.merge', [
            'first' => $first,
            'second' => $second,
            'recommended' => Category::preferredForMerge($first, $second),
        ]);
    }

    public function merge(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_id' => ['required', 'integer', 'min:1'],
            'second_id' => ['required', 'integer', 'min:1', 'different:first_id'],
            'keep_id' => ['required', 'integer', 'min:1'],
        ]);

        $firstId = (int) $data['first_id'];
        $secondId = (int) $data['second_id'];
        $keepId = (int) $data['keep_id'];

        if ($firstId === $secondId) {
            throw ValidationException::withMessages(['second_id' => 'Choose two different categories to merge.']);
        }

        if ($keepId !== $firstId && $keepId !== $secondId) {
            throw ValidationException::withMessages(['keep_id' => 'Choose one of the two categories to keep.']);
        }

        $removeId = $keepId === $firstId ? $secondId : $firstId;

        $result = DB::transaction(function () use ($firstId, $secondId, $keepId, $removeId): ?array {
            $categories = Category::query()->whereIn('id', [$firstId, $secondId])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $keep = $categories->get($keepId);
            $remove = $categories->get($removeId);

            if ($keep === null || $remove === null) {
                return null;
            }

            $remove->products()->withTrashed()->update(['category_id' => $keep->id]);
            $remove->delete();

            return [$keep->name, $remove->name];
        }, 3);

        if ($result === null) {
            return redirect()->route('admin.categories.duplicates')
                ->with('error', 'One of the categories no longer exists. No categories were merged.');
        }

        return redirect()->route('admin.categories.duplicates')
            ->with('success', "{$result[1]} was merged into {$result[0]}. Uploaded image files were retained.");
    }

    private function categoryNameWords(string $name): array
    {
        $normalized = Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim()->toString();

        return $normalized === '' ? [] : explode(' ', $normalized);
    }

    private function categoryNamesMayMatch(array $first, array $second): bool
    {
        if ($first === [] || $second === []) {
            return false;
        }

        if (count($first) > count($second)) {
            [$first, $second] = [$second, $first];
        }

        foreach ($first as $word) {
            $found = false;

            foreach ($second as $index => $candidate) {
                $length = max(strlen($word), strlen($candidate));
                $distance = $length >= 6 ? min(2, intdiv($length, 5)) : 0;

                if ($word === $candidate || ($distance > 0 && levenshtein($word, $candidate) <= $distance)) {
                    unset($second[$index]);
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                return false;
            }
        }

        return true;
    }

    public function create(): View
    {
        return view('admin.categories.create', [
            'category' => new Category(['is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request);
        $image = $data['image'] ?? null;
        $imageUrl = $data['image_url'] ?? null;
        unset($data['image'], $data['image_url'], $data['remove_image']);

        if ($image) {
            $data['image_path'] = $image->store('categories', 'public');
        } elseif ($imageUrl) {
            $data['image_url'] = $imageUrl;
        }

        $category = Category::query()->create($data);

        return redirect()->route('admin.categories.index')->with('success', "{$category->name} was added.");
    }

    public function edit(Category $category): View
    {
        return view('admin.categories.edit', compact('category'));
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $data = $this->validatedData($request, $category);
        $image = $data['image'] ?? null;
        $imageUrl = $data['image_url'] ?? null;
        $removeImage = $request->boolean('remove_image');
        $oldImagePath = $category->image_path;
        unset($data['image'], $data['image_url'], $data['remove_image']);

        if ($image) {
            $data['image_path'] = $image->store('categories', 'public');
            $data['image_url'] = null;
        } elseif ($request->filled('image_url')) {
            $data['image_path'] = null;
            $data['image_url'] = $imageUrl;
        } elseif ($removeImage) {
            $data['image_path'] = null;
            $data['image_url'] = null;
        }

        $category->update($data);

        if ($oldImagePath && ($image || $request->filled('image_url') || $removeImage)) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return redirect()->route('admin.categories.index')->with('success', "{$category->name} was updated.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return back()->with('error', 'Move or delete this category’s products before deleting the category.');
        }

        if ($category->products()->onlyTrashed()->exists()) {
            return back()->with('error', 'This category has archived products. Restore and move them before deleting the category.');
        }

        $name = $category->name;
        $imagePath = $category->image_path;
        $category->delete();

        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return redirect()->route('admin.categories.index')->with('success', "{$name} was deleted.");
    }

    public function destroyEmpty(): RedirectResponse
    {
        $deleted = DB::transaction(function () {
            return Category::query()->whereDoesntHave('products', fn ($query) => $query->withTrashed())->lockForUpdate()->get()
                ->filter(fn (Category $category) => $category->delete());
        }, 3);

        $redirect = redirect()->route('admin.categories.index');

        if ($deleted->isEmpty()) {
            return $redirect->with('error', 'There are no empty categories to delete.');
        }

        Storage::disk('public')->delete($deleted->pluck('image_path')->filter()->unique()->values()->all());

        $count = $deleted->count();

        return $redirect->with('success', "Deleted {$count} empty ".Str::plural('category', $count).'.');
    }

    private function validatedData(Request $request, ?Category $category = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('categories', 'name')->ignore($category)],
            'description' => ['nullable', 'string', 'max:160'],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'remove_image' => ['sometimes', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $data['slug'] = Str::slug($data['name']);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
