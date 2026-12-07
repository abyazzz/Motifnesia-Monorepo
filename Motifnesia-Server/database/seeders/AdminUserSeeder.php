<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Existing Legacy Admin
        User::firstOrCreate(
            ['email' => 'admin@motifnesia.com'],
            [
                'name' => 'admin',
                'full_name' => 'Admin Motifnesia',
                'password' => Hash::make('admin123'),
                'role' => 'admin',
                'admin_role' => 'owner',
            ]
        );

        // 2. Demo Owner
        $this->syncAdmin('owner', 'Super Admin Owner', fn () => Hash::make('owner123'));

        // 3. Demo Finance
        $this->syncAdmin('finance', 'Admin Finance', fn () => Hash::make('finance123'));

        // 4. Demo Kasir
        $this->syncAdmin('kasir', 'Admin Kasir', fn () => Hash::make('kasir123'));

        // 5. Demo Gudang
        $this->syncAdmin('gudang', 'Admin Gudang', fn () => Hash::make('gudang123'));

        // 6. Customer abay
        User::firstOrCreate(
            ['email' => 'abay@gmail.com'],
            [
                'name' => 'abay',
                'full_name' => 'Muhammad Abyaz Zaydan',
                'password' => Hash::make('123456'),
                'role' => 'customer',
            ]
        );
    }

    private function syncAdmin(string $role, string $fullName, \Closure $passwordHash): void
    {
        $user = User::firstOrNew(['email' => "{$role}@motifnesia.com"]);

        if ($user->exists && $user->role !== 'admin') {
            throw new \LogicException("Email seed untuk admin {$role} sudah dipakai akun non-admin.");
        }

        if (! $user->exists) {
            $user->name = $role;
            $user->password = $passwordHash();
        }

        $user->fill([
            'full_name' => $fullName,
            'role' => 'admin',
            'admin_role' => $role,
        ])->save();
    }
}
