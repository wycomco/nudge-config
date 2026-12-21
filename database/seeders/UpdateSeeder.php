<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class UpdateSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->call([
            MajorOperatingSystemSeeder::class,
            MinorOperatingSystemSeeder::class,
            HardwareModelSeeder::class,
        ]);

        // The seeders upsert through the query builder, which fires no model events,
        // so record the data update as a whole.
        activity('audit')
            ->event('seeded')
            ->log('macOS versions and hardware models updated by UpdateSeeder');
    }
}
