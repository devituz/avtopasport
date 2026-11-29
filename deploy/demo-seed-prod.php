<?php

declare(strict_types=1);

// Prod'ga demo ma'lumot yuklash — KUCHLI parollar bilan. `php artisan tinker` ichida bajariladi:
//   docker exec -i <app> php artisan tinker < deploy/demo-seed-prod.php > /opt/avtopasport/DEMO_CREDENTIALS
// DemoSeeder faqat local/testing/demo muhitida ishlaydi va hammaga 'password' beradi. Bu skript:
//   1) faqat BO'SH bazada ishlaydi (users = 0),
//   2) seeder'ni shu jarayon uchungina 'demo' muhitida yurgizadi,
//   3) darhol har bir demo akkauntga 20 belgili tasodifiy parol beradi,
//   4) telefon/rol/parolni FAQAT stdout'ga chiqaradi (chaqiruvchi uni 0600 faylga yo'naltiradi).

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

if (User::query()->count() > 0) {
    fwrite(STDERR, "XATO: baza bo'sh emas — demo yuklanmadi.\n");
    exit(1);
}

$realEnv = app()->environment();
app()['env'] = 'demo';
Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\DemoSeeder', '--force' => true]);
$seedOutput = Artisan::output();
app()['env'] = $realEnv;

$roles = [
    '+998900000001' => 'Super admin (/admin)',
    '+998900000002' => 'Moderator (/admin)',
    '+998900000010' => 'Turbo Servis admini (/workshop)',
    '+998900000011' => 'Turbo Servis ustasi (/workshop)',
    '+998900000020' => 'Avto Usta Pro admini (/workshop)',
    '+998900000021' => 'Avto Usta Pro ustasi (/workshop)',
    '+998900000030' => 'Mashina egasi — Chevrolet Cobalt (/login)',
    '+998900000031' => 'Mashina egasi — BYD Song Plus (/login)',
];

$lines = [];
foreach (User::query()->orderBy('id')->get() as $user) {
    $password = Str::password(20, symbols: false);
    $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
    $lines[] = sprintf('%-15s %-45s %s', $user->phone, $roles[$user->phone] ?? $user->name, $password);
}

preg_match('~https?://\S+/s/\S+~', $seedOutput, $share);

echo "AvtoPasport — prod demo akkauntlari (https://autopassport.uz)\n";
echo 'Yaratildi: '.now()->format('d.m.Y H:i')."\n";
echo "Bu fayl maxfiy (0600). Parollarni hakatondan keyin almashtiring yoki akkauntlarni o'chiring.\n\n";
echo sprintf("%-15s %-45s %s\n", 'TELEFON', 'ROL', 'PAROL');
echo implode("\n", $lines)."\n\n";
echo 'Xaridor havolasi (Cobalt, 7 kun): '.($share[0] ?? '—')."\n";
