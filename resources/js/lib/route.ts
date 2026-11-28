// Ziggy `@routes` global funksiyasining tiplangan o'ramasi.

type RouteParams = Record<string, unknown> | string | number | (string | number)[];

export function route(name: string, params?: RouteParams, absolute?: boolean): string {
    return globalThis.route(name, params, absolute);
}

export function isCurrentRoute(name: string): boolean {
    try {
        return globalThis.route().current(name);
    } catch {
        return false;
    }
}
