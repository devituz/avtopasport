import { QRCodeSVG } from 'qrcode.react';
import { useT } from '@/lib/i18n';
import { cn } from './cn';

export function QrCode({ value, size = 160, className, title }: { value: string; size?: number; className?: string; title?: string }) {
    const { t } = useT();
    return (
        <div className={cn('inline-block rounded-2xl bg-white p-3 ring-1 ring-slate-200', className)}>
            <QRCodeSVG value={value} size={size} level="M" marginSize={0} title={title ?? t('QR kod')} bgColor="#ffffff" fgColor="#0f172a" />
        </div>
    );
}

export default QrCode;
