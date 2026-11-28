// Formatlash yordamchilari: sanalar dd.mm.yyyy, sonlar "102 000 km" (TZ NFR-10, ARCHITECTURE §14.1).

const numberFormatter = (() => {
    try {
        return new Intl.NumberFormat('uz');
    } catch {
        return new Intl.NumberFormat('ru');
    }
})();

export function formatNumber(value: number | null | undefined): string {
    if (value === null || value === undefined || Number.isNaN(value)) return '—';
    // Guruh ajratgichi sifatida oddiy bo'shliq — barcha brauzerlarda bir xil ko'rinadi.
    return numberFormatter.format(value).replace(/[  ,]/g, ' ');
}

export function formatKm(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : `${formatNumber(value)} km`;
}

export function formatSum(value: number | null | undefined): string {
    return value === null || value === undefined ? '—' : `${formatNumber(value)} so‘m`;
}

/** "2024-03-05" yoki ISO sana -> "05.03.2024" (vaqt zonasi siljishisiz). */
export function formatDate(value: string | null | undefined): string {
    if (!value) return '—';
    const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(value);
    if (match && value.length <= 10) return `${match[3]}.${match[2]}.${match[1]}`;
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '—';
    const dd = String(date.getDate()).padStart(2, '0');
    const mm = String(date.getMonth() + 1).padStart(2, '0');
    return `${dd}.${mm}.${date.getFullYear()}`;
}

export function daysBetween(fromIso: string, to: Date = new Date()): number {
    const from = new Date(fromIso);
    return Math.floor((to.getTime() - from.getTime()) / 86_400_000);
}

export function pluralCount(value: number, noun: string): string {
    return `${formatNumber(value)} ta ${noun}`;
}
