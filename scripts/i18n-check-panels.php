<?php

declare(strict_types=1);

/**
 * Filament panellari va backend domen matnlari uchun i18n tekshiruvi (uz → ru).
 *
 *  1) `app/Filament`, `app/Enums`, `app/Actions`, `app/Notifications`, `app/Support`, `resources/views/filament`
 *     bo'ylab `__('…')` / `trans('…')` / `trans_choice('…')` / `@lang('…')` kalitlarini yig'adi va
 *     `lang/panels/ru.json` + `lang/ru.json` da yo'qlarini chiqaradi.
 *  2) Evristika: `__()` ga o'ralmagan literal matnlar (`->label('…')`, `->title('…')`, `Section::make('…')`,
 *     `new DomainException('…')` va h.k.).
 *  3) Placeholder (`:name`) lar kalit va ruscha qiymatda bir xilmi.
 *
 * Ishlatish: `php scripts/i18n-check-panels.php` — muammo bo'lmasa 0 bilan chiqadi.
 */
$root = dirname(__DIR__);
$dirs = ['app/Filament', 'app/Enums', 'app/Actions', 'app/Notifications', 'app/Support', 'resources/views/filament'];

/** @var array<string, string> $ru */
$ru = [];
foreach (['lang/panels/ru.json', 'lang/ru.json'] as $file) {
    $path = $root.'/'.$file;
    if (is_file($path)) {
        $decoded = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $ru += is_array($decoded) ? $decoded : [];
    }
}

$keys = [];        // key => list<location>
$unwrapped = [];   // list<string>

$files = [];
foreach ($dirs as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $files[] = $f->getPathname();
        }
    }
}
sort($files);

$unquote = static function (string $literal): string {
    $q = $literal[0];
    $body = substr($literal, 1, -1);

    return $q === "'"
        ? str_replace(["\\'", '\\\\'], ["'", '\\'], $body)
        : stripcslashes($body);
};

// Foydalanuvchiga ko'rinadigan matn qabul qiladigan metodlar (birinchi argument).
$textMethods = 'label|title|body|placeholder|helperText|hint|description|heading|subheading|modalHeading|modalDescription|'
    .'modalSubmitActionLabel|modalCancelActionLabel|emptyStateHeading|emptyStateDescription|tooltip|successNotificationTitle|'
    .'failureNotificationTitle|badgeTooltip|trueLabel|falseLabel|placeholderText|confirmationText|noSearchResultsMessage|'
    .'searchPrompt|loadingMessage|addActionLabel|reorderActionLabel|deleteActionLabel|validationMessages';
$textMakers = 'Section|Step|Tab|Fieldset|Text|NavigationGroup|Stat';

$looksLikeText = static fn (string $s): bool => preg_match('/\p{L}{2,}/u', $s) === 1
    && preg_match('/^(heroicon-|[a-z0-9_.\-\/]+$|[A-Z0-9_]+$|https?:)/', $s) !== 1;

foreach ($files as $file) {
    $rel = substr($file, strlen($root) + 1);
    $code = (string) file_get_contents($file);
    $isBlade = str_ends_with($file, '.blade.php');

    if ($isBlade) {
        // Blade: __('…') / @lang('…') / trans('…') — oddiy regex (Blade ichida PHP token'lari aralash).
        preg_match_all('/(?:__|trans|trans_choice|@lang)\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/u', $code, $m, PREG_OFFSET_CAPTURE);
        foreach ($m[1] as [$lit, $offset]) {
            $line = substr_count(substr($code, 0, $offset), "\n") + 1;
            $keys[$unquote($lit)][] = "$rel:$line";
        }

        // O'ralmagan matn: teglar orasidagi o'zbekcha so'zlar (Blade direktivalari va {{ }} dan tashqari).
        $stripped = preg_replace(['/@\w+\s*\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', '/\{\{.*?\}\}/s', '/\{!!.*?!!\}/s', '/@php.*?@endphp/s', '/<style.*?<\/style>/s', '/<script.*?<\/script>/s', '/\{\{--.*?--\}\}/s'], '', $code) ?? '';
        if (preg_match_all('/>\s*([^<>@{}]*\p{L}{3,}[^<>@{}]*?)\s*</u', $stripped, $tm)) {
            foreach ($tm[1] as $text) {
                $text = trim($text);
                if ($text !== '' && preg_match('/^[\p{P}\s\d·—–-]*$/u', $text) !== 1 && preg_match('/[$]|->/', $text) !== 1) {
                    $unwrapped[] = "$rel: matn «".mb_substr($text, 0, 80).'»';
                }
            }
        }
        if (preg_match_all('/\b(?:placeholder|title|aria-label|alt|label)="([^"{]*\p{L}{3,}[^"{]*)"/u', $stripped, $am)) {
            foreach ($am[1] as $text) {
                $unwrapped[] = "$rel: atribut «".mb_substr($text, 0, 80).'»';
            }
        }

        continue;
    }

    $tokens = token_get_all($code);
    $n = count($tokens);
    $sig = []; // muhim token'lar (bo'shliq/izohsiz)
    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $sig[] = $t;
    }
    $count = count($sig);
    $text = static fn ($t): string => is_array($t) ? $t[1] : $t;
    $line = static fn ($t): int => is_array($t) ? $t[2] : 0;

    for ($i = 0; $i < $count; $i++) {
        $t = $sig[$i];
        if (! is_array($t) || $t[0] !== T_STRING) {
            continue;
        }
        $name = $t[1];
        $next = $sig[$i + 1] ?? null;
        $arg = $sig[$i + 2] ?? null;
        if ($text($next) !== '(' || ! is_array($arg) || $arg[0] !== T_CONSTANT_ENCAPSED_STRING) {
            continue;
        }
        $after = $sig[$i + 3] ?? null;
        $prev = $sig[$i - 1] ?? null;
        $value = $unquote($arg[1]);

        if (in_array($name, ['__', 'trans', 'trans_choice'], true) && ! in_array($text($prev), ['->', '::', 'function'], true)) {
            $keys[$value][] = "$rel:".$line($arg);

            continue;
        }

        // Faqat to'liq literal argument (`'…'` keyin `)` yoki `,`) — `'a'.$b` kabi birikmalar ham ko'rsatiladi.
        $isTextMethod = $text($prev) === '->' && preg_match('/^('.$textMethods.')$/', $name) === 1;
        $isMaker = $text($prev) === '::' && $name === 'make' && preg_match('/^('.$textMakers.')$/', $text($sig[$i - 2] ?? '')) === 1;
        $isException = $text($prev) === 'new' && preg_match('/Exception$/', $name) === 1;

        if (($isTextMethod || $isMaker || $isException) && $looksLikeText($value)) {
            $unwrapped[] = "$rel:".$line($arg)." $name('".mb_substr($value, 0, 70)."')";
        }
    }

    // `Notification::make()->title('…')` va `withMessages(['x' => '…'])` — `=> 'Matn …'` ko'rinishidagi massiv qiymatlari.
    for ($i = 0; $i < $count; $i++) {
        $t = $sig[$i];
        if (is_array($t) && $t[0] === T_DOUBLE_ARROW) {
            $v = $sig[$i + 1] ?? null;
            $end = $sig[$i + 2] ?? null;
            if (is_array($v) && $v[0] === T_CONSTANT_ENCAPSED_STRING && in_array($text($end), [',', ']', ')'], true)) {
                $s = $unquote($v[1]);
                // Bo'shliqli, kamida 2 so'zli, katta harf bilan boshlanuvchi matn — texnik qiymat emas.
                if (preg_match('/^\p{Lu}\p{Ll}+.*\s\p{L}{2,}/u', $s) === 1 && ! str_contains($s, '\\')) {
                    $unwrapped[] = "$rel:".$line($v)." => '".mb_substr($s, 0, 70)."'";
                }
            }
        }
    }
}

// Ataylab o'ralmaydigan joylar (texnik / CLI / log).
$ignore = [
    '#^app/Support/AuditLogger\.php#',       // audit:verify CLI xabarlari
    '#^app/Support/ErrorPage\.php#',         // 1-agent (xato sahifalari)
    '#^app/Support/Seo\.php#',               // 3-agent (SEO, schema.org qiymatlari)
    '#^app/Support/ShareOgImage\.php#',      // ichki GD xatosi (log), foydalanuvchiga chiqmaydi
    "#placeholder\\('01 A 123 BC'\\)#",      // davlat raqami namunasi (texnik)
];
$unwrapped = array_values(array_filter($unwrapped, static function (string $row) use ($ignore): bool {
    foreach ($ignore as $re) {
        if (preg_match($re, $row) === 1) {
            return false;
        }
    }

    return true;
}));

$missing = [];
$placeholderMismatch = [];
foreach ($keys as $key => $where) {
    if (! array_key_exists($key, $ru)) {
        $missing[] = '  '.json_encode($key, JSON_UNESCAPED_UNICODE).'  ('.$where[0].')';

        continue;
    }
    preg_match_all('/:([a-z_]+)/', $key, $a);
    preg_match_all('/:([a-z_]+)/', (string) $ru[$key], $b);
    $pa = array_unique($a[1]);
    $pb = array_unique($b[1]);
    sort($pa);
    sort($pb);
    if ($pa !== $pb) {
        $placeholderMismatch[] = '  '.json_encode($key, JSON_UNESCAPED_UNICODE).' → '.json_encode($ru[$key], JSON_UNESCAPED_UNICODE);
    }
}

printf("Kalitlar: %d (fayllar: %d), ru lug'atda: %d\n", count($keys), count($files), count($ru));

if ($missing !== []) {
    echo "\nru tarjimasi YO'Q (".count($missing)."):\n".implode("\n", $missing)."\n";
}
if ($placeholderMismatch !== []) {
    echo "\nPlaceholder mos emas (".count($placeholderMismatch)."):\n".implode("\n", $placeholderMismatch)."\n";
}
if ($unwrapped !== []) {
    echo "\n__() ga o'ralmagan bo'lishi mumkin (".count($unwrapped)."):\n  ".implode("\n  ", $unwrapped)."\n";
}

$problems = count($missing) + count($placeholderMismatch) + count($unwrapped);
echo "\nMuammolar: $problems\n";
exit($problems === 0 ? 0 : 1);
