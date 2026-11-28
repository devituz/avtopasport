import type { SharedProps } from './index';

type RouteParams = Record<string, unknown> | string | number | (string | number)[];

interface ZiggyRouter {
    current(name?: string, params?: RouteParams): boolean;
    has(name: string): boolean;
}

declare global {
    /** Ziggy — Blade `@routes` direktivasi global `route()` funksiyasini beradi. */
    function route(name: string, params?: RouteParams, absolute?: boolean): string;
    function route(): ZiggyRouter;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}

export {};
