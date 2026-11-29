<?php

declare(strict_types=1);

use App\Actions\Sharing\CreateShareLink;
use App\Actions\Sharing\RevokeShareLink;
use App\Enums\VisitStatus;
use App\Models\ShareLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehiclePlate;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->withoutVite();
    config(['app.url' => 'https://autopassport.uz']);
});

afterEach(function (): void {
    File::deleteDirectory(storage_path('framework/cache/og'));
});

/**
 * HTML'dagi `<meta name|property="…" content="…">` qiymati.
 */
function seoMeta(TestResponse $response, string $key): ?string
{
    $html = (string) $response->getContent();
    $pattern = '/<meta (?:name|property)="'.preg_quote($key, '/').'" content="([^"]*)"/u';

    return preg_match($pattern, $html, $m) === 1 ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5) : null;
}

function seoLink(TestResponse $response, string $rel, ?string $hreflang = null): ?string
{
    $html = (string) $response->getContent();
    $attr = $hreflang === null ? '' : ' hreflang="'.preg_quote($hreflang, '/').'"';

    return preg_match('/<link rel="'.$rel.'"'.$attr.' href="([^"]*)"/', $html, $m) === 1 ? $m[1] : null;
}

/**
 * @return array{token: string, link: ShareLink, owner: User, vehicle: Vehicle}
 */
function seoShareFixture(): array
{
    $owner = User::factory()->create(['name' => 'Aziz Karimov', 'phone' => '+998901112233']);
    ['vehicle' => $vehicle] = makeOwnedVehicle($owner);
    $vehicle->forceFill(['brand' => 'Chevrolet', 'model' => 'Cobalt', 'year' => 2019])->save();
    VehiclePlate::factory()->create(['vehicle_id' => $vehicle->getKey(), 'plate' => '01A123BC', 'valid_to' => null]);

    foreach ([[42_100, 60], [55_300, 30], [68_400, 5]] as [$km, $daysAgo]) {
        makeVisit([
            'vehicle_id' => $vehicle->getKey(),
            'odometer_km' => $km,
            'visit_date' => now()->subDays($daysAgo)->toDateString(),
        ], VisitStatus::Confirmed);
    }

    ['token' => $token, 'link' => $link] = app(CreateShareLink::class)->handle($owner, $vehicle, 7, null);

    return ['token' => $token, 'link' => $link, 'owner' => $owner, 'vehicle' => $vehicle];
}

describe('Landing', function (): void {
    it('uz: title, description, canonical, hreflang, og:locale, JSON-LD', function (): void {
        $response = $this->get('/')->assertOk();
        $html = (string) $response->getContent();

        expect($html)->toContain('<html lang="uz"')
            ->and($html)->toContain('<title inertia>AvtoPasport — mashinaning tasdiqlangan xizmat tarixi</title>')
            ->and(mb_strlen((string) seoMeta($response, 'description')))->toBeLessThanOrEqual(160)
            ->and(seoMeta($response, 'description'))->toContain('probeg nazorati')
            ->and(seoMeta($response, 'robots'))->toStartWith('index, follow')
            ->and(seoLink($response, 'canonical'))->toBe('https://autopassport.uz/')
            ->and(seoLink($response, 'alternate', 'uz'))->toBe('https://autopassport.uz/')
            ->and(seoLink($response, 'alternate', 'ru'))->toBe('https://autopassport.uz/ru')
            ->and(seoLink($response, 'alternate', 'x-default'))->toBe('https://autopassport.uz/')
            ->and(seoMeta($response, 'og:locale'))->toBe('uz_UZ')
            ->and(seoMeta($response, 'og:locale:alternate'))->toBe('ru_RU')
            ->and(seoMeta($response, 'og:url'))->toBe('https://autopassport.uz/')
            ->and(seoMeta($response, 'og:image'))->toStartWith('https://autopassport.uz/images/og/avtopasport-og.jpg')
            ->and(seoMeta($response, 'og:image:width'))->toBe('1200')
            ->and(seoMeta($response, 'og:image:height'))->toBe('630')
            ->and(seoMeta($response, 'og:image:alt'))->not->toBeEmpty()
            ->and(seoMeta($response, 'twitter:card'))->toBe('summary_large_image');

        preg_match('#<script type="application/ld\+json">(.+?)</script>#s', $html, $m);
        $jsonLd = json_decode($m[1] ?? '', true, flags: JSON_THROW_ON_ERROR);
        $types = array_column($jsonLd['@graph'], '@type');

        expect($types)->toBe(['Organization', 'WebSite', 'WebApplication'])
            ->and($types)->not->toContain('FAQPage')
            ->and($html)->not->toContain('AggregateRating')
            ->and($jsonLd['@graph'][0]['logo']['url'])->toBe('https://autopassport.uz/icon-512.png')
            ->and($jsonLd['@graph'][2]['applicationCategory'])->toBe('UtilitiesApplication');
    });

    it('ru: alohida matn, canonical /ru, og:locale ru_RU va ruscha OG rasm', function (): void {
        $response = $this->get('/ru')->assertOk();
        $html = (string) $response->getContent();

        expect($html)->toContain('<html lang="ru"')
            ->and($html)->toContain('<title inertia>AvtoPasport — подтверждённая история обслуживания авто</title>')
            ->and(seoMeta($response, 'description'))->toContain('подтверждённая автосервисами')
            ->and(seoLink($response, 'canonical'))->toBe('https://autopassport.uz/ru')
            ->and(seoLink($response, 'alternate', 'uz'))->toBe('https://autopassport.uz/')
            ->and(seoLink($response, 'alternate', 'x-default'))->toBe('https://autopassport.uz/')
            ->and(seoMeta($response, 'og:locale'))->toBe('ru_RU')
            ->and(seoMeta($response, 'og:locale:alternate'))->toBe('uz_UZ')
            ->and(seoMeta($response, 'og:image'))->toStartWith('https://autopassport.uz/images/og/avtopasport-og-ru.jpg');

        expect(public_path('images/og/avtopasport-og-ru.jpg'))->toBeFile()
            ->and(getimagesize(public_path('images/og/avtopasport-og-ru.jpg')))->toMatchArray([0 => 1200, 1 => 630])
            ->and(filesize(public_path('images/og/avtopasport-og-ru.jpg')))->toBeLessThan(200 * 1024);
    });
});

it('login/register indekslanadi, garaj va xato sahifasi noindex', function (): void {
    $login = $this->get('/login')->assertOk();
    expect(seoMeta($login, 'robots'))->toBe('index, follow')
        ->and(seoLink($login, 'canonical'))->toBe('https://autopassport.uz/login');

    // QR landing (mehmon) — noindex.
    ['vehicle' => $vehicle] = makeOwnedVehicle();
    $qr = $this->get('/v/'.$vehicle->public_id)->assertOk();
    expect(seoMeta($qr, 'robots'))->toBe('noindex, nofollow')
        ->and((string) $qr->getContent())->not->toContain('application/ld+json');

    // Garaj va kabinet sahifalari (komponent bo'yicha) — noindex, nofollow.
    foreach (['Garage/Index' => '/garage', 'Garage/VehicleShow' => '/garage/vehicles/abc'] as $component => $path) {
        $meta = Seo::forPage(Request::create($path), ['component' => $component]);
        expect($meta['robots'])->toBe('noindex, nofollow')
            ->and($meta['json_ld'])->toBe([]);
    }

    $missing = $this->get('/bunday-sahifa-yoq')->assertNotFound();
    expect(seoMeta($missing, 'robots'))->toBe('noindex, nofollow')
        ->and(seoLink($missing, 'canonical'))->toBeNull();
});

describe('Xaridor havolasi /s/{token}', function (): void {
    it('boy oldindan ko\'rinish, lekin noindex va shaxsiy ma\'lumotsiz', function (): void {
        ['token' => $token] = seoShareFixture();

        $response = $this->get('/s/'.$token)->assertOk();
        $html = (string) $response->getContent();

        expect(seoMeta($response, 'og:title'))->toBe('Chevrolet Cobalt 2019 — xizmat tarixi')
            ->and(seoMeta($response, 'og:description'))->toBe('3 ta tasdiqlangan xizmat · oxirgi probeg 68 400 km · ogohlantirish yo‘q · AvtoPasport hisobot')
            ->and(seoMeta($response, 'description'))->toBe(seoMeta($response, 'og:description'))
            ->and(seoMeta($response, 'robots'))->toBe('noindex, nofollow')
            ->and(seoMeta($response, 'og:image'))->toStartWith('https://autopassport.uz/og/s/'.$token.'.jpg?v=')
            ->and(seoMeta($response, 'og:url'))->toBeNull()
            ->and(seoLink($response, 'canonical'))->toBeNull()
            ->and($html)->not->toContain('Aziz Karimov')
            ->and($html)->not->toContain('+998901112233')
            ->and($html)->not->toContain('01A123BC');

        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    });

    it('?lang=ru — ruscha matn va ko\'plik shakllari', function (): void {
        ['token' => $token] = seoShareFixture();

        $response = $this->get('/s/'.$token.'?lang=ru')->assertOk();

        expect(seoMeta($response, 'og:title'))->toBe('Chevrolet Cobalt 2019 — история обслуживания')
            ->and(seoMeta($response, 'og:description'))->toBe('3 подтверждённых обслуживания · последний пробег 68 400 км · предупреждений нет · отчёт AvtoPasport')
            ->and(seoMeta($response, 'og:locale'))->toBe('ru_RU')
            ->and(seoMeta($response, 'og:image'))->toContain('lang=ru');
    });

    it('bekor qilingan havola — umumiy meta (mashina nomi yo\'q), noindex', function (): void {
        ['token' => $token, 'link' => $link, 'owner' => $owner] = seoShareFixture();
        app(RevokeShareLink::class)->handle($owner, $link);

        $response = $this->get('/s/'.$token)->assertStatus(410);

        expect(seoMeta($response, 'og:title'))->toBe('Mashina tarixi — so‘zda emas, ustaxona yozuvida')
            ->and(seoMeta($response, 'robots'))->toBe('noindex, nofollow')
            ->and((string) $response->getContent())->not->toContain('Cobalt');
    });

    it('dinamik OG rasm: 200, image/jpeg, 1200×630, ommaviy kesh; view_count oshmaydi', function (): void {
        ['token' => $token, 'link' => $link] = seoShareFixture();

        $response = $this->get('/og/s/'.$token.'.jpg')->assertOk();
        $bytes = (string) $response->getContent();
        $size = getimagesizefromstring($bytes);

        expect($response->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and($response->headers->get('Cache-Control'))->toContain('public')
            ->and($response->headers->get('Cache-Control'))->toContain('max-age=3600')
            ->and($size[0] ?? null)->toBe(1200)
            ->and($size[1] ?? null)->toBe(630)
            ->and($link->fresh()?->view_count)->toBe(0);

        // Ikkinchi so'rov keshdan — bir xil baytlar.
        expect((string) $this->get('/og/s/'.$token.'.jpg')->getContent())->toBe($bytes)
            ->and((string) $this->get('/og/s/'.$token.'.jpg?lang=ru')->assertOk()->getContent())->not->toBe($bytes);
    });

    it('OG rasm: bekor qilingan yoki noma\'lum havola — umumiy statik rasm', function (): void {
        ['token' => $token, 'link' => $link, 'owner' => $owner] = seoShareFixture();
        app(RevokeShareLink::class)->handle($owner, $link);

        $generic = (string) file_get_contents(public_path('images/og/avtopasport-og.jpg'));

        $revoked = $this->get('/og/s/'.$token.'.jpg')->assertOk();
        expect($revoked->headers->get('Content-Type'))->toBe('image/jpeg')
            ->and(file_get_contents($revoked->baseResponse->getFile()->getPathname()))->toBe($generic);

        $this->get('/og/s/'.str_repeat('x', 43).'.jpg')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    });
});

it('sitemap.xml: faqat ommaviy sahifalar, hreflang alternativlari bilan', function (): void {
    $response = $this->get('/sitemap.xml')->assertOk();
    $xml = (string) $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $doc = simplexml_load_string($xml);
    expect($doc)->not->toBeFalse();

    $doc->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    $doc->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
    $locs = array_map('strval', $doc->xpath('//s:url/s:loc'));

    expect($locs)->toBe([
        'https://autopassport.uz/',
        'https://autopassport.uz/ru',
        'https://autopassport.uz/register',
        'https://autopassport.uz/login',
    ])
        ->and($doc->xpath('//s:url[1]/x:link[@hreflang="ru"]/@href')[0]->__toString())->toBe('https://autopassport.uz/ru')
        ->and($doc->xpath('//s:url[1]/s:lastmod')[0]->__toString())->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and($xml)->not->toContain('/garage')
        ->and($xml)->not->toContain('/s/');
});

it('robots.txt: yopiq bo\'limlar, preview bot\'lariga /s/ ochiq, sitemap mutlaq URL', function (): void {
    $response = $this->get('/robots.txt')->assertOk();
    $text = (string) $response->getContent();

    expect($response->headers->get('Content-Type'))->toContain('text/plain');

    foreach (['/garage', '/admin', '/workshop', '/s/', '/v/', '/evidence', '/vehicle-photos', '/livewire'] as $path) {
        expect($text)->toContain('Disallow: '.$path."\n");
    }

    expect($text)->toContain("User-agent: *\nAllow: /\n")
        ->and($text)->toContain("User-agent: TelegramBot\n")
        ->and($text)->toContain("User-agent: Twitterbot\n")
        ->and($text)->toContain('Allow: /s/')
        ->and($text)->toContain('Sitemap: https://autopassport.uz/sitemap.xml')
        ->and(public_path('robots.txt'))->not->toBeFile();
});
