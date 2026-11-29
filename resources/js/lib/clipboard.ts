import { toast } from 'sonner';
import { t } from './i18n';

export async function copyText(text: string, success = t('Nusxalandi')): Promise<void> {
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            const area = document.createElement('textarea');
            area.value = text;
            area.setAttribute('readonly', '');
            area.style.position = 'fixed';
            area.style.opacity = '0';
            document.body.appendChild(area);
            area.select();
            document.execCommand('copy');
            area.remove();
        }
        toast.success(success);
    } catch {
        toast.error(t('Nusxalab bo‘lmadi. Matnni qo‘lda belgilab oling.'));
    }
}

export function canWebShare(): boolean {
    return typeof navigator !== 'undefined' && typeof navigator.share === 'function';
}

export async function webShare(data: { title: string; text?: string; url: string }): Promise<void> {
    try {
        await navigator.share(data);
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') return;
        await copyText(data.url, t('Havola nusxalandi'));
    }
}
