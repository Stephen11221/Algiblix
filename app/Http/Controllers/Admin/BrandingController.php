<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class BrandingController extends Controller
{
    public function edit(): View
    {
        $settings = DB::table('settings')->whereIn('key', ['store_name', 'store_logo_path', 'store_logo_size', 'store_favicon_path'])->pluck('value', 'key');

        return view('admin.branding', [
            'storeName' => $settings['store_name'] ?? 'Agilix',
            'logoPath' => $settings['store_logo_path'] ?? '',
            'logoSize' => (int) ($settings['store_logo_size'] ?? 100),
            'faviconPath' => $settings['store_favicon_path'] ?? '',
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $previous = DB::table('settings')->whereIn('key', ['store_logo_path', 'store_favicon_path'])->pluck('value', 'key');
        $oldLogo = $previous['store_logo_path'] ?? '';
        $oldFavicon = $previous['store_favicon_path'] ?? '';
        $hasLogo = $request->hasFile('logo') || ($oldLogo && ! $request->boolean('remove_logo'));

        $data = $request->validate([
            'store_name' => [Rule::requiredIf(! $hasLogo), 'nullable', 'string', 'max:80'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'logo_size' => ['sometimes', 'required', 'integer', 'min:50', 'max:200'],
            'remove_logo' => ['sometimes', 'boolean'],
            'favicon' => ['nullable', 'file', 'mimes:ico,png', 'extensions:ico,png', 'max:1024', 'dimensions:max_width=1024,max_height=1024'],
            'remove_favicon' => ['sometimes', 'boolean'],
        ]);

        $logoPath = $oldLogo;
        $faviconPath = $oldFavicon;
        $newPaths = [];

        try {
            if ($request->hasFile('logo')) {
                $logoPath = $request->file('logo')->store('branding', 'public');

                if ($logoPath === false) {
                    throw new RuntimeException('Unable to store the logo.');
                }
                $newPaths[] = $logoPath;
            } elseif ($request->boolean('remove_logo')) {
                $logoPath = '';
            }

            if ($request->hasFile('favicon')) {
                $faviconPath = $request->file('favicon')->store('branding', 'public');

                if ($faviconPath === false) {
                    throw new RuntimeException('Unable to store the favicon.');
                }
                $newPaths[] = $faviconPath;
            } elseif ($request->boolean('remove_favicon')) {
                $faviconPath = '';
            }

            $settings = [
                ['key' => 'store_name', 'value' => $data['store_name'] ?? ''],
                ['key' => 'store_logo_path', 'value' => $logoPath],
                ['key' => 'store_favicon_path', 'value' => $faviconPath],
            ];

            if (array_key_exists('logo_size', $data)) {
                $settings[] = ['key' => 'store_logo_size', 'value' => (string) $data['logo_size']];
            }

            DB::table('settings')->upsert($settings, ['key'], ['value']);
        } catch (Throwable $exception) {
            if ($newPaths !== [] && ! Storage::disk('public')->delete($newPaths)) {
                report(new RuntimeException('Unable to remove branding files after a failed update.'));
            }

            throw $exception;
        }

        foreach ([$oldLogo !== $logoPath ? $oldLogo : '', $oldFavicon !== $faviconPath ? $oldFavicon : ''] as $oldPath) {
            if ($oldPath && ! Storage::disk('public')->delete($oldPath)) {
                throw new RuntimeException('Unable to delete a previous branding file.');
            }
        }

        return redirect()->route('admin.branding.edit')->with('success', 'Store branding updated.');
    }
}
