import { tk } from '@/lib/i18n';

/**
 * Landing fotosuratlari (Unsplash License). Fayllar: public/images/landing/{name}-{640|1280|1920|2560}.{avif,webp,jpg}.
 * width/height — eng katta (2560) variantning haqiqiy o'lchami: brauzer joyni oldindan ajratadi (CLS yo'q).
 * Mualliflar va havolalar: public/images/landing/CREDITS.md.
 */
export interface LandingPhoto {
    name: string;
    width: number;
    height: number;
    /** Tarjima kaliti (o'zbekcha) — ko'rsatishda t() (Photo). */
    alt: string;
    author: string;
    url: string;
}

const photo = (name: string, height: number, alt: string, author: string, url: string): LandingPhoto => ({ name, width: 2560, height, alt, author, url });

export const PHOTOS = {
    hero: photo(
        'hero-workshop',
        1707,
        tk('Avtoservis sexi: kapoti ochiq qora sedan, tepada ko‘targichdagi mashina, chapda usta asboblari aravachasi'),
        'Mustafa Sheikhmouss',
        'https://unsplash.com/photos/black-cars-in-auto-repair-shop-JrC5BK-kWYE',
    ),
    odometer: photo(
        'odometer',
        1707,
        tk('Spidometr yaqindan: mexanik probeg hisoblagichi 56 947 ni ko‘rsatmoqda'),
        'Wesley Tingey',
        'https://unsplash.com/photos/a-close-up-of-a-speedometer-on-a-car-a3U-6Do1w8k',
    ),
    workshopRecord: photo(
        'workshop-record',
        1707,
        tk('Usta ustaxonadagi ish stolida noutbukka bajarilgan ishni yozmoqda, yonida ko‘targichdagi mashinalar'),
        'Wenhao Wang',
        'https://unsplash.com/photos/mechanic-using-laptop-in-repair-shop-wmiNQQ9mj6c',
    ),
    mechanicEngine: photo(
        'mechanic-engine',
        1707,
        tk('Usta fonar bilan dvigatel bo‘linmasini tekshirmoqda'),
        'Mustafa Sheikhmouss',
        'https://unsplash.com/photos/mechanic-inspecting-car-engine-in-workshop-u8QJCR9j-6s',
    ),
    ownerPhone: photo(
        'owner-phone',
        1708,
        tk('Mashina egasi oq avtomobili yonida turib telefonda tarixni ko‘rmoqda'),
        'Sevadis',
        'https://unsplash.com/photos/man-using-smartphone-beside-white-car-7mlzrrOJJs8',
    ),
    buyerInspect: photo(
        'buyer-inspect',
        1440,
        tk('Ikki kishi cho‘kkalab kumush rang avtomobil g‘ildiragi va kuzovini ko‘zdan kechirmoqda'),
        'Vitaly Gariev',
        'https://unsplash.com/photos/men-inspecting-car-wheel-in-showroom-baSpOSDuAoo',
    ),
    ownerWorkshop: photo(
        'owner-workshop',
        1920,
        tk('Ustaxonada usta planshet bilan mashina egasiga ko‘targichdagi mashinaning g‘ildiragini ko‘rsatmoqda'),
        'Mehmet Talha Onuk',
        'https://unsplash.com/photos/a-man-and-a-woman-looking-under-a-car-6AbkEt7-lCA',
    ),
    street: photo(
        'tashkent-street',
        1707,
        tk('Toshkent ko‘chasi: Sirk binosi oldidan o‘tayotgan qora sedan'),
        'Slava Denisov',
        'https://unsplash.com/photos/a-car-driving-down-a-street-next-to-a-tall-building-DFcI2o0aosc',
    ),
} satisfies Record<string, LandingPhoto>;
