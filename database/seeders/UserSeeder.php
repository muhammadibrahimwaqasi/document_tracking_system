<?php

namespace Database\Seeders;

use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Creates one login for every office that has no user yet (for the pilot / testing).
 * Safe to run again: offices that already have a user are skipped.
 * All of these share SEED_PASSWORD, so change them before real use.
 *
 *   php artisan db:seed --class=UserSeeder
 */
class UserSeeder extends Seeder
{
    private const ROLES = [
        'dc' => 'admin',
        'ri' => 'ri_operator',
        'adc' => 'officer',
        'acr' => 'officer',
        'hq' => 'officer',
        'branch' => 'branch',
        'ac' => 'ac_mukh',
        'mukh' => 'ac_mukh',
    ];

    public function run(): void
    {
        $password = Hash::make(env('SEED_PASSWORD', 'ChangeMe-123'));
        $created = [];

        foreach (Office::orderBy('id')->get() as $office) {
            if (User::where('office_id', $office->id)->exists()) {
                continue;
            }

            $base = Str::slug($office->name, '.');
            $email = $base.'@example.com';
            $n = 1;
            while (User::where('email', $email)->exists()) {
                $email = $base.(++$n).'@example.com';
            }

            $role = self::ROLES[$office->type] ?? 'branch';

            User::forceCreate([
                'name' => $office->name.' User',
                'email' => $email,
                'password' => $password,
                'email_verified_at' => now(),
                'office_id' => $office->id,
                'role' => $role,
                'is_active' => true,
            ]);

            $created[] = [$office->name, $email, $role];
        }

        $this->command?->table(['Office', 'Email', 'Role'], $created);
    }
}
