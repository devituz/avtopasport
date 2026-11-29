import { motion, useReducedMotion } from 'motion/react';
import { History } from 'lucide-react';
import type { Visit, VisitVariant } from '../types';
import { useT } from '@/lib/i18n';
import { cn } from './cn';
import { TRUST_LEVEL_STYLE } from './trust';
import { EmptyState } from './ui/EmptyState';
import { VisitCard } from './VisitCard';

export interface TimelineProps {
    visits: Visit[];
    variant: VisitVariant;
    onAcknowledge?: (id: string) => void;
    onDispute?: (id: string) => void;
    emptyTitle?: string;
    emptyDescription?: string;
    className?: string;
}

/** Vertikal xizmat tarixi: har tashrif — ochiladigan VisitCard, nuqta rangi ishonch darajasiga mos. */
export function Timeline({ visits, variant, onAcknowledge, onDispute, emptyTitle, emptyDescription, className }: TimelineProps) {
    const reduce = useReducedMotion();
    const { t } = useT();

    if (visits.length === 0) {
        return (
            <EmptyState
                className={className}
                icon={<History className="size-6" />}
                title={emptyTitle ?? t('Hali tashriflar yo‘q')}
                description={emptyDescription ?? t('Ustaxona tashrifni qayd etib, tasdiqlagach u shu yerda paydo bo‘ladi.')}
            />
        );
    }

    return (
        <ol className={cn('relative space-y-4', className)} aria-label={t('Xizmat tarixi')}>
            <span aria-hidden className="absolute top-3 bottom-3 left-[11px] w-px bg-slate-200 dark:bg-slate-800" />
            {visits.map((visit, i) => (
                <motion.li
                    key={visit.public_id}
                    className="relative pl-9 has-[[data-trust-popover]]:z-20 print:!transform-none print:!opacity-100"
                    initial={reduce ? false : { opacity: 0, y: 8 }}
                    whileInView={{ opacity: 1, y: 0 }}
                    viewport={{ once: true, margin: '-40px' }}
                    transition={{ duration: 0.22, delay: Math.min(i, 6) * 0.04, ease: 'easeOut' }}
                >
                    <span
                        aria-hidden
                        className="absolute top-6 left-0 grid size-6 place-items-center rounded-full bg-white ring-1 ring-slate-200 dark:bg-slate-950 dark:ring-slate-700"
                    >
                        <span className={cn('size-2.5 rounded-full', TRUST_LEVEL_STYLE[visit.trust.level].dot)} />
                    </span>
                    <VisitCard visit={visit} variant={variant} onAcknowledge={onAcknowledge} onDispute={onDispute} />
                </motion.li>
            ))}
        </ol>
    );
}

export default Timeline;
