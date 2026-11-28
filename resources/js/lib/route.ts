// Ziggy `@routes` global funksiyasining tiplangan o'ramasi.

type RouteParams = Record<string, unknown> | string | number | (string | number)[];

export function route(name: string, params?: RouteParams, absolute?: boolean): string {
    return globalThis.route(name, params, absolute);
}

/** Marshrut Ziggy ro'yxatida bormi (backend hali qo'shmagan bo'lishi mumkin bo'lgan amallar uchun). */
export function hasRoute(name: string): boolean {
    try {
        return globalThis.route().has(name);
    } catch {
        return false;
    }
}

export function isCurrentRoute(name: string): boolean {
    try {
        return globalThis.route().current(name);
    } catch {
        return false;
    }
}
