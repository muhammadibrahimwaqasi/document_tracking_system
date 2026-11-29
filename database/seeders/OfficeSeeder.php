<?php

namespace Database\Seeders;

use App\Models\Office;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class OfficeSeeder extends Seeder
{
    public function run(): void
    {
        $dc = Office::create(['name' => 'DC', 'type' => 'dc']);
        $ri = Office::create(['name' => 'R&I Branch', 'type' => 'ri', 'parent_id' => $dc->id]);

        // NOTE: The list below assumes ADC-II as per the provided structure (confirm if required).
        // "All Mukhtiarkars and ACs": add them from the Admin screen with type 'mukh' or 'ac';
        // ADC/ACR/HQ can forward to all of them.
        $tree = [
            ['ADC-I',     'adc', ['B.F Branch', 'Arms Branch', 'Revenue Branch', 'Est Branch']],
            ['ADC-II',    'adc', ['Acc Branch', 'DLC Branch', 'P/P Branch', 'Jurisdiction Branch']],
            ['ACR',       'acr', ['D Branch', 'G Branch']],
            ['Mukh (HQ)', 'hq',  ['Litiga Branch']],
        ];

        foreach ($tree as [$name, $type, $branches]) {
            $officer = Office::create(['name' => $name, 'type' => $type, 'parent_id' => $dc->id]);
            foreach ($branches as $b) {
                Office::create(['name' => $b, 'type' => 'branch', 'parent_id' => $officer->id]);
            }
        }

        // Initial logins. Password comes from SEED_PASSWORD env, change immediately.
        $pw = Hash::make(env('SEED_PASSWORD', 'ChangeMe-123'));
        User::forceCreate(['name' => 'DC Admin', 'email' => 'dc@example.com', 'password' => $pw,
            'office_id' => $dc->id, 'role' => 'admin']);
        User::forceCreate(['name' => 'R&I Operator', 'email' => 'ri@example.com', 'password' => $pw,
            'office_id' => $ri->id, 'role' => 'ri_operator']);
    }
}
