/** "+998 90 123 45 67" ko'rinishida maska (kiritish paytida). */
export function formatPhoneInput(raw: string): string {
    // Foydalanuvchi tayyor "+998 " prefiksidan keyin yana "+998..." deb yozsa — oxirgi "+" dan keyingisini olamiz.
    const lastPlus = raw.lastIndexOf('+');
    let digits = (lastPlus > 0 ? raw.slice(lastPlus) : raw).replace(/\D/g, '');
    if (digits.startsWith('998')) digits = digits.slice(3);
    digits = digits.slice(0, 9);
    const parts = [digits.slice(0, 2), digits.slice(2, 5), digits.slice(5, 7), digits.slice(7, 9)].filter(Boolean);
    return '+998' + (parts.length ? ' ' + parts.join(' ') : ' ');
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
