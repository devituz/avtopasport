/** XSRF cookie'dan token (Laravel `XSRF-TOKEN`). */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * «Burilish» (T027): servisga qo'ng'iroq / xarita bosilganini qayd etadi — ustaxona panelidagi
 * «Saytdan kelgan mijozlar» hisoblagichi. Xato bo'lsa jim o'tadi (havola baribir ochiladi).
 */
export function trackWorkshopContact(url: string | null | undefined, channel: 'call' | 'map', source: 'share' | 'garage'): void {
    if (!url) return;
    try {
        void fetch(url, {
            method: 'POST',
            keepalive: true,
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ channel, source }),
        }).catch(() => undefined);
    } catch {
        // e'tiborsiz
    }
}
