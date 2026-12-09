<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $credentials = [
            'name' => config('admin.name'),
            'email' => strtolower(trim((string) config('admin.email'))),
            'password' => config('admin.password'),
        ];

        if (collect($credentials)->every(fn (mixed $value): bool => blank($value))) {
            $this->command?->warn('Admin seeding skipped. Set ADMIN_NAME, ADMIN_EMAIL, and ADMIN_PASSWORD to configure an administrator.');

            return;
        }

        $validated = Validator::make($credentials, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', Password::min(12)],
        ])->validate();

        $admin = User::query()->firstOrNew(['email' => $validated['email']]);
        $isNewAdmin = ! $admin->exists;
        $admin->name = $validated['name'];

        if ($isNewAdmin) {
            $admin->password = $validated['password'];
        }

        $admin->forceFill(['is_admin' => true])->save();

        $this->command?->info("Administrator account is ready for {$admin->email}.");
    }
}
