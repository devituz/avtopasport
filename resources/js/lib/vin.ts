// VIN yordamchilari (FR-2.1). Server baribir tekshiradi — bu faqat jonli maslahat uchun.

const VIN_RE = /^[A-HJ-NPR-Z0-9]{17}$/;
const TRANSLIT: Record<string, number> = {
    A: 1, B: 2, C: 3, D: 4, E: 5, F: 6, G: 7, H: 8,
    J: 1, K: 2, L: 3, M: 4, N: 5, P: 7, R: 9,
    S: 2, T: 3, U: 4, V: 5, W: 6, X: 7, Y: 8, Z: 9,
};
const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 10, 0, 9, 8, 7, 6, 5, 4, 3, 2];

export function normalizeVin(value: string): string {
    // VIN'da I, O, Q bo'lmaydi (ISO 3779) — odatda 1/0 ni adashib yozish; avtomatik tuzatamiz (server ham shunday).
    return value.toUpperCase().replace(/[\s-]+/g, '').replace(/I/g, '1').replace(/[OQ]/g, '0').slice(0, 17);
}

export function isValidVin(vin: string): boolean {
    return VIN_RE.test(vin);
}

/**
 * 9-belgi (nazorat raqami) faqat Shimoliy Amerika VIN'larida majburiy (WMI birinchi belgisi 1–5).
 * O'zbekistonda yig'ilgan (XWB…) va ko'p Osiyo/Yevropa VIN'larida u nazorat raqami emas.
 * Server: App\Support\VinValidator::checkDigitApplies.
 */
export function vinCheckDigitApplies(vin: string): boolean {
    return isValidVin(vin) && /^[1-5]/.test(vin);
}

/** Ogohlantirish ko'rsatilsinmi: faqat nazorat raqami qo'llanadigan VIN'da va u mos kelmasa. */
export function vinCheckDigitWarning(vin: string): boolean {
    return vinCheckDigitApplies(vin) && !vinCheckDigitMatches(vin);
}

/** ISO 3779 / NA 9-belgi (nazorat raqami). Faqat ogohlantirish uchun. */
export function vinCheckDigitMatches(vin: string): boolean {
    if (!isValidVin(vin)) return false;
    let sum = 0;
    for (let i = 0; i < 17; i++) {
        const ch = vin[i];
        const value = /\d/.test(ch) ? Number(ch) : (TRANSLIT[ch] ?? 0);
        sum += value * WEIGHTS[i];
    }
    const rem = sum % 11;
    const expected = rem === 10 ? 'X' : String(rem);
    return vin[8] === expected;
}
