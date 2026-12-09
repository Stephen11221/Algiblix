<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomepageSlide;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class HomepageSlideController extends Controller
{
    public function index(): View
    {
        return view('admin.homepage-slides.index', [
            'slides' => HomepageSlide::query()->orderBy('sort_order')->orderBy('id')->paginate(12),
        ]);
    }

    public function create(): View
    {
        return view('admin.homepage-slides.create', [
            'slide' => new HomepageSlide(['is_active' => true]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedData($request, true);
        $image = $data['image'] ?? null;
        unset($data['image'], $data['image_url'], $data['remove_image']);

        if ($image) {
            $data['image_path'] = $image->store('homepage-slides', 'public');
        } else {
            $data['image_url'] = $request->input('image_url');
        }

        $slide = HomepageSlide::query()->create($data);

        return redirect()->route('admin.slides.index')->with('success', "“{$slide->title}” was added.");
    }

    public function edit(HomepageSlide $slide): View
    {
        return view('admin.homepage-slides.edit', compact('slide'));
    }

    public function update(Request $request, HomepageSlide $slide): RedirectResponse
    {
        $data = $this->validatedData($request);
        $image = $data['image'] ?? null;
        $imageUrl = $data['image_url'] ?? null;
        $removeImage = $request->boolean('remove_image');
        $oldImagePath = $slide->image_path;
        unset($data['image'], $data['image_url'], $data['remove_image']);

        if ($image) {
            $data['image_path'] = $image->store('homepage-slides', 'public');
            $data['image_url'] = null;
        } elseif ($request->filled('image_url')) {
            $data['image_path'] = null;
            $data['image_url'] = $imageUrl;
        } elseif ($removeImage) {
            $data['image_path'] = null;
            $data['image_url'] = null;
        }

        $slide->update($data);

        if ($oldImagePath && ($image || $request->filled('image_url') || $removeImage)) {
            Storage::disk('public')->delete($oldImagePath);
        }

        return redirect()->route('admin.slides.index')->with('success', "“{$slide->title}” was updated.");
    }

    public function destroy(HomepageSlide $slide): RedirectResponse
    {
        $title = $slide->title;
        $imagePath = $slide->image_path;
        $slide->delete();

        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return redirect()->route('admin.slides.index')->with('success', "“{$title}” was deleted.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedData(Request $request, bool $requireImage = false): array
    {
        return $request->validate([
            'eyebrow' => ['required', 'string', 'max:120'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:500'],
            'button_text' => ['required', 'string', 'max:80'],
            'button_url' => [
                'required',
                'string',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || preg_match('/^(https?:\/\/[^\s\\\\]+|tel:\+?[0-9]+|\/(?![\/\\\\])[^\s\\\\]*|#[A-Za-z0-9_-]+)$/i', $value) !== 1) {
                        $fail('Enter an http(s) URL, telephone link, or same-site path.');
                    }
                },
            ],
            'image' => array_values(array_filter(['nullable', $requireImage ? 'required_without:image_url' : null, 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'])),
            'image_url' => array_values(array_filter(['nullable', $requireImage ? 'required_without:image' : null, 'url:http,https', 'max:2048'])),
            'remove_image' => ['sometimes', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['sometimes', 'boolean'],
        ]) + [
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
