export const PHONE_PREFIX = '+998';
export const PHONE_LOCAL_LENGTH = 9;

/**
 * Istalgan kiritishdan (yozish, paste, autofill) 9 ta mahalliy raqamni ajratadi.
 * Mamlakat kodi olib tashlanadi: raqamlar 9 tadan ko'p va "998" bilan boshlansa
 * ("+998 90 000 00 30", "998900000030", "+998" dan keyin yana to'liq raqam).
 */
export function phoneLocalDigits(raw: string): string {
    return splitPhoneDigits(raw).local;
}

function splitPhoneDigits(raw: string): { all: string; local: string; stripped: number } {
    let digits = raw.replace(/\D/g, '');
    let stripped = 0;
    // Mamlakat kodi faqat TO'LIQ raqam kelganda olib tashlanadi (998 + 9 raqam = 12+), ya'ni paste/autofill.
    // Avval "> 9" edi: "99 8xx xx xx" (Beeline) raqamining mahalliy qismi o'zi "998…" bilan boshlanadi va to'la
    // maydonga bitta raqam qo'shilganda uni mamlakat kodi deb kesib tashlardi — raqamni tahrirlab bo'lmasdi.
    // "+998" ikki marta kelgan bo'lsa ham (prefiks + to'liq raqam) hammasi olib tashlanadi.
    while (digits.length >= PHONE_LOCAL_LENGTH + 3 && digits.startsWith('998')) {
        digits = digits.slice(3);
        stripped += 3;
    }
    return { all: digits, local: digits.slice(0, PHONE_LOCAL_LENGTH), stripped };
}

/**
 * PhoneInput'ning `value` propi ("+998…" — maydonning o'zi chiqargan qiymat, yoki serverdan/eski formadan) -> 9 ta mahalliy raqam.
 * "+998" prefiksi raqam to'liq bo'lmasa ham olib tashlanadi: "+9989" -> "9", "+99899812" -> "99812".
 * (phoneLocalDigits() buni qilolmaydi — u "998" ni faqat 12+ raqamda kesadi, aks holda "99 8xx" raqamlar buzilardi.
 * Shu farq tufayli 20b7012 dan keyin chala raqam "+998…" bo'lib qaytib, maydonga "99 8…" bo'lib tushardi.)
 */
export function phoneValueLocalDigits(value: string | null | undefined): string {
    const v = (value ?? '').trim();
    return phoneLocalDigits(v.startsWith(PHONE_PREFIX) ? v.slice(PHONE_PREFIX.length) : v);
}

/** 9 ta mahalliy raqam -> "90 123 45 67" (to'liq bo'lmasa — borini). */
export function formatPhoneLocal(digits: string): string {
    const d = digits.replace(/\D/g, '').slice(0, PHONE_LOCAL_LENGTH);
    return [d.slice(0, 2), d.slice(2, 5), d.slice(5, 7), d.slice(7, 9)].filter(Boolean).join(' ');
}

/** Serverga yuboriladigan qiymat: "+998901234567" (bo'sh bo'lsa — ''). */
export function phoneToE164(localDigits: string): string {
    const d = phoneLocalDigits(localDigits);
    return d ? PHONE_PREFIX + d : '';
}

/** Formatlangan mahalliy satrda `count` ta raqamdan keyingi kursor o'rni. */
export function caretAfterDigits(formatted: string, count: number): number {
    if (count <= 0) return 0;
    let seen = 0;
    for (let i = 0; i < formatted.length; i++) {
        if (/\d/.test(formatted[i]) && ++seen === count) return i + 1;
    }
    return formatted.length;
}

/**
 * Maydondagi xom qiymat + kursor o'rnidan yangi holatni hisoblaydi (sof funksiya).
 * Kursor "o'zidan oldingi raqamlar soni" bo'yicha saqlanadi — formatlashda sakramaydi.
 */
export function applyPhoneInput(raw: string, caret: number | null = null): { digits: string; formatted: string; caret: number } {
    const split = splitPhoneDigits(raw);
    let all = split.all;
    let before = caret === null ? Number.POSITIVE_INFINITY : raw.slice(0, caret).replace(/\D/g, '').length - split.stripped;
    // "998 90 …" ni raqamma-raqam OXIRIGA yozayotgan odam: 10–11-raqamda "998" — mamlakat kodi.
    // O'rtadan tahrir qilinganda esa bu raqamning o'z qismi (99 8xx…), olib tashlanmaydi.
    if (all.length > PHONE_LOCAL_LENGTH && all.startsWith('998') && before >= all.length) {
        all = all.slice(3);
        before -= 3;
    }
    let local = all;
    // To'la maydonga o'rtadan raqam yozilsa — "ustidan yozish": kursordan keyingi ortiqcha raqam(lar) o'chadi,
    // oxirgi raqam emas. Foydalanuvchi bitta raqamni tuzatmoqchi, qolganlari surilib ketmasin.
    if (all.length > PHONE_LOCAL_LENGTH && Number.isFinite(before) && before > 0 && before < all.length) {
        const excess = all.length - PHONE_LOCAL_LENGTH;
        local = all.slice(0, before) + all.slice(before + excess);
    }
    local = local.slice(0, PHONE_LOCAL_LENGTH);
    const formatted = formatPhoneLocal(local);
    const count = Math.max(0, Math.min(local.length, before));
    return { digits: local, formatted, caret: caretAfterDigits(formatted, count) };
}

/**
 * Maydondagi o'zgarish (input event) -> yangi holat. applyPhoneInput() ustiga: faqat bo'sh joy (ajratuvchi) o'chirilgan
 * bo'lsa (raqamlar o'zgarmagan, satr qisqargan) — Backspace undan OLDINGI raqamni, Delete KEYINGI raqamni o'chiradi.
 * Aks holda formatlash bo'sh joyni qaytarib qo'yadi va tugma "ishlamagandek" bo'ladi. Mobil klaviaturada ham ishlaydi
 * (keydown emas, inputType bo'yicha).
 */
export function applyPhoneEdit(
    raw: string,
    caret: number | null,
    prevDigits: string,
    inputType?: string,
): { digits: string; formatted: string; caret: number } {
    const prevFormatted = formatPhoneLocal(prevDigits);
    if (caret !== null && raw.length < prevFormatted.length && raw.replace(/\D/g, '') === prevDigits) {
        if (inputType === 'deleteContentForward') {
            let i = caret;
            while (i < raw.length && !/\d/.test(raw[i])) i++;
            if (i < raw.length) return applyPhoneInput(raw.slice(0, i) + raw.slice(i + 1), caret);
        } else {
            let i = caret - 1;
            while (i >= 0 && !/\d/.test(raw[i])) i--;
            if (i >= 0) return applyPhoneInput(raw.slice(0, i) + raw.slice(i + 1), i);
        }
    }
    return applyPhoneInput(raw, caret);
}

/** "+998 90 123 45 67" ko'rinishida maska (to'liq satr kerak bo'lgan joylar uchun). */
export function formatPhoneInput(raw: string): string {
    const local = formatPhoneLocal(phoneLocalDigits(raw));
    return local ? `${PHONE_PREFIX} ${local}` : `${PHONE_PREFIX} `;
}

export function formatPhone(phone: string | null | undefined): string {
    if (!phone) return '—';
    const d = phone.replace(/\D/g, '');
    if (d.length !== 12) return phone;
    return `+${d.slice(0, 3)} ${d.slice(3, 5)} ${d.slice(5, 8)} ${d.slice(8, 10)} ${d.slice(10, 12)}`;
}

/** "01A123BC" -> "01 A 123 BC" (ko'rsatish uchun). */
export function formatPlate(plate: string | null | undefined): string {
    if (!plate) return '—';
    const m = /^(\d{2})([A-Z])(\d{3})([A-Z]{2})$/.exec(plate);
    if (m) return `${m[1]} ${m[2]} ${m[3]} ${m[4]}`;
    const l = /^(\d{2})(\d{3})([A-Z]{3})$/.exec(plate);
    if (l) return `${l[1]} ${l[2]} ${l[3]}`;
    return plate;
}
