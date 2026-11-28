import { Clock, ShieldCheck } from 'lucide-react';
import { Badge } from '@/Components/ui';

export function VehicleStatusBadge({ status, label, ownership }: { status: string; label: string; ownership?: string | null }) {
    if (ownership === 'pending_verification') {
        return (
            <Badge tone="warning">
                <Clock className="size-3" /> Tekshiruvda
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
