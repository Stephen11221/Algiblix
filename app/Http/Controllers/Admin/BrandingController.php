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

class BrandingController extends Controller
{
    public function edit(): View
    {
        $settings = DB::table('settings')->whereIn('key', ['store_name', 'store_logo_path', 'store_logo_size'])->pluck('value', 'key');

        return view('admin.branding', [
            'storeName' => $settings['store_name'] ?? 'Agilix',
            'logoPath' => $settings['store_logo_path'] ?? '',
            'logoSize' => (int) ($settings['store_logo_size'] ?? 100),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $oldLogo = DB::table('settings')->where('key', 'store_logo_path')->value('value');
        $hasLogo = $request->hasFile('logo') || ($oldLogo && ! $request->boolean('remove_logo'));

        $data = $request->validate([
            'store_name' => [Rule::requiredIf(! $hasLogo), 'nullable', 'string', 'max:80'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000'],
            'logo_size' => ['sometimes', 'required', 'integer', 'min:50', 'max:200'],
            'remove_logo' => ['sometimes', 'boolean'],
        ]);

        $logoPath = $oldLogo ?? '';

        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store('branding', 'public');

            if ($logoPath === false) {
                throw new RuntimeException('Unable to store the logo.');
            }
        } elseif ($request->boolean('remove_logo')) {
            $logoPath = '';
        }

        $settings = [
            ['key' => 'store_name', 'value' => $data['store_name'] ?? ''],
            ['key' => 'store_logo_path', 'value' => $logoPath],
        ];

        if (array_key_exists('logo_size', $data)) {
            $settings[] = ['key' => 'store_logo_size', 'value' => (string) $data['logo_size']];
        }

        DB::table('settings')->upsert($settings, ['key'], ['value']);

        if ($oldLogo && $oldLogo !== $logoPath && ! Storage::disk('public')->delete($oldLogo)) {
            throw new RuntimeException('Unable to delete the previous logo.');
        }

        return redirect()->route('admin.branding.edit')->with('success', 'Store branding updated.');
    }
}
