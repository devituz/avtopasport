import { Clock, ShieldCheck, ShieldX } from 'lucide-react';
import { Badge } from '@/Components/ui';
import { useT } from '@/lib/i18n';

export function VehicleStatusBadge({ status, label, ownership }: { status: string; label: string; ownership?: string | null }) {
    const { t } = useT();
    if (ownership === 'pending_verification') {
        return (
            <Badge tone="warning">
                <Clock className="size-3" /> {t('Tekshiruvda')}
            </Badge>
        );
    }
    if (ownership === 'rejected') {
        return (
            <Badge tone="danger">
                <ShieldX className="size-3" /> {t('Rad etilgan')}
            </Badge>
        );
    }
    return (
        <Badge tone={status === 'verified' ? 'success' : status === 'claimed' ? 'info' : 'gray'}>
            {status === 'verified' && <ShieldCheck className="size-3" />}
            {label}
        </Badge>
    );
}
