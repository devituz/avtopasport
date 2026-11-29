import { Gauge } from 'lucide-react';
import { useId } from 'react';
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';
import type { OdometerPoint } from '../types';
import { useT } from '@/lib/i18n';
import { cn } from './cn';
import { formatDate, formatKm, formatNumber } from './format';
import { EmptyState } from './ui/EmptyState';

type DotProps = { cx?: number; cy?: number; payload?: OdometerPoint; index?: number };

function PointDot({ cx, cy, payload }: DotProps) {
    if (cx === undefined || cy === undefined || !payload) return null;
    if (payload.anomaly) {
        return (
            <g>
                <circle cx={cx} cy={cy} r={9} fill="#f43f5e" fillOpacity={0.2} />
                <circle cx={cx} cy={cy} r={5} fill="#f43f5e" stroke="#fff" strokeWidth={2} />
            </g>
        );
    }
    return <circle cx={cx} cy={cy} r={3.5} fill="#10b981" stroke="#fff" strokeWidth={1.5} />;
}

function ChartTooltip({ active, payload }: { active?: boolean; payload?: ReadonlyArray<{ payload: OdometerPoint }> }) {
    const { t } = useT();
    if (!active || !payload?.length) return null;
    const point = payload[0].payload;
    return (
        <div className="rounded-xl bg-white px-3 py-2 text-sm shadow-lg ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-700">
            <p className="text-xs text-slate-500 dark:text-slate-400">{formatDate(point.date)}</p>
            <p className="font-semibold tabular-nums text-slate-900 dark:text-slate-50">{formatKm(point.km)}</p>
            {point.anomaly && <p className="mt-0.5 text-xs font-medium text-rose-600 dark:text-rose-400">{t('Probeg kamaygan — anomaliya')}</p>}
        </div>
    );
}

/** Probeg grafigi: gradient area, anomaliya nuqtalari qizil. */
export function OdometerChart({ points, className, height = 240 }: { points: OdometerPoint[]; className?: string; height?: number }) {
    const gradientId = useId().replace(/:/g, '');
    const { t, tChoice, locale } = useT();

    if (points.length === 0) {
        return (
            <EmptyState
                className={className}
                icon={<Gauge className="size-6" />}
                title={t('Probeg ma’lumoti yo‘q')}
                description={t('Tasdiqlangan tashriflar paydo bo‘lgach, grafik shu yerda chiziladi.')}
            />
        );
    }

    const anomalies = points.filter((p) => p.anomaly).length;
    // O'q yorlig'i "oy.yil": bir oyda bir nechta tashrif bo'lsa yorliq takrorlanmasin — har oyga bitta belgi.
    const monthLabel = (date: string) => formatDate(date).slice(3);
    const monthTicks = points.filter((p, i) => i === 0 || monthLabel(p.date) !== monthLabel(points[i - 1].date)).map((p) => p.date);

    return (
        <div className={cn('w-full', className)}>
            <div
                className="text-slate-200 dark:text-slate-800"
                style={{ height }}
                role="img"
                aria-label={
                    t('Probeg grafigi: :points, oxirgisi :km', { points: tChoice(':count ta nuqta', points.length), km: formatKm(points[points.length - 1].km) }) +
                    (anomalies ? `, ${tChoice(':count ta anomaliya', anomalies)}` : '')
                }
            >
                <ResponsiveContainer width="100%" height="100%">
                    <AreaChart data={points} margin={{ top: 12, right: 12, bottom: 0, left: 0 }}>
                        <defs>
                            <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stopColor="#10b981" stopOpacity={0.35} />
                                <stop offset="100%" stopColor="#10b981" stopOpacity={0} />
                            </linearGradient>
                        </defs>
                        <CartesianGrid stroke="currentColor" strokeDasharray="3 3" vertical={false} />
                        <XAxis
                            dataKey="date"
                            ticks={monthTicks}
                            tickFormatter={monthLabel}
                            tick={{ fontSize: 11, fill: '#94a3b8' }}
                            tickLine={false}
                            axisLine={false}
                            minTickGap={24}
                        />
                        <YAxis
                            tickFormatter={(v: number) => (v >= 1000 ? `${formatNumber(Math.round(v / 1000))}${t('k')}`.replace(/ /g, '\u00a0') : String(v))}
                            tick={{ fontSize: 11, fill: '#94a3b8' }}
                            tickLine={false}
                            axisLine={false}
                            width={locale === 'ru' ? 62 : 44}
                        />
                        <Tooltip content={<ChartTooltip />} cursor={{ stroke: '#94a3b8', strokeDasharray: '4 4' }} />
                        <Area
                            type="monotone"
                            dataKey="km"
                            stroke="#10b981"
                            strokeWidth={2.5}
                            fill={`url(#${gradientId})`}
                            dot={<PointDot />}
                            activeDot={{ r: 6, fill: '#10b981', stroke: '#fff', strokeWidth: 2 }}
                            isAnimationActive={typeof window !== 'undefined' && !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches}
                        />
                    </AreaChart>
                </ResponsiveContainer>
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-4 text-xs text-slate-500 dark:text-slate-400">
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-full bg-emerald-500" /> {t('Qayd etilgan probeg')}
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-full bg-rose-500" /> {t('Anomaliya (oldingi yozuvdan kam)')}
                </span>
            </div>
        </div>
    );
}

export default OdometerChart;
