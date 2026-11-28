<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Model event'lari o'chirilmaydi (WithoutModelEvents yo'q): public_id, ServiceVisit/ServiceItem guard'lari
 * va audit zanjiri event'larga tayanadi.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing', 'demo'])) {
            $this->command->warn("DemoSeeder faqat local/testing/demo muhitida ishlaydi (hammaning paroli 'password').");

            return;
        }

        $this->call(DemoSeeder::class);
    }
}
