import type { OdometerPoint, Visit } from '../../types';

type Translate = (key: string) => string;

// Landingdagi namuna (haqiqiy ma'lumot emas). Matnlar joriy tilda (ustaxona va usta nomlari tarjima qilinmaydi).
export const sampleVisits = (t: Translate): Visit[] => [
    {
        public_id: 'demo-3',
        visit_date: '2026-09-14',
        odometer_km: 86_400,
        status: 'confirmed',
        workshop: { name: 'Turbo Servis', city: t('Toshkent'), verified: true },
        mechanic_name: 'Aziz K.',
        confirmed_by_name: 'Bekzod R.',
        items: [
            { category: 'engine_oil', category_label: t('Motor moyi'), action: 'replaced', action_label: t('Almashtirildi'), description: t('5W-30 sintetik moy va moy filtri'), part_name: t('Moy filtri') },
            { category: 'brakes', category_label: t('Tormoz tizimi'), action: 'inspected', action_label: t('Tekshirildi'), description: t('Old kolodkalar 60% qolgan'), part_name: null },
        ],
        evidence: [],
        trust: { score: 85, level: 'high', flags: ['no_evidence'] },
        owner_ack: true,
        disputed: false,
        is_correction: false,
        entered_at: '2026-09-14T12:00:00+05:00',
    },
    {
        public_id: 'demo-2',
        visit_date: '2026-03-02',
        odometer_km: 71_900,
        status: 'confirmed',
        workshop: { name: 'Avto Usta Pro', city: t('Samarqand'), verified: false },
        mechanic_name: 'Sardor M.',
        confirmed_by_name: 'Sardor M.',
        items: [{ category: 'suspension', category_label: t('Osma (hodovoy)'), action: 'replaced', action_label: t('Almashtirildi'), description: t('Old amortizatorlar'), part_name: t('Amortizator') }],
        evidence: [],
        trust: { score: 45, level: 'medium', flags: ['workshop_unverified', 'self_confirmed', 'no_evidence'] },
        owner_ack: true,
        disputed: false,
        is_correction: false,
        entered_at: '2026-03-03T09:00:00+05:00',
    },
    {
        public_id: 'demo-1',
        visit_date: '2025-11-20',
        odometer_km: 58_300,
        status: 'confirmed',
        workshop: { name: 'Turbo Servis', city: t('Toshkent'), verified: true },
        mechanic_name: 'Aziz K.',
        confirmed_by_name: 'Bekzod R.',
        items: [{ category: 'diagnostics', category_label: t('Diagnostika'), action: 'inspected', action_label: t('Tekshirildi'), description: t('Kompyuter diagnostikasi'), part_name: null }],
        evidence: [],
        trust: { score: 39, level: 'low', flags: ['odometer_anomaly', 'no_evidence'] },
        owner_ack: false,
        disputed: false,
        odometer_anomaly: true,
        is_correction: false,
        entered_at: '2025-11-20T15:00:00+05:00',
    },
];

/** Namunadagi ustaxonalar soni (tilga bog'liq emas). */
export const SAMPLE_WORKSHOPS = 2;

export const SAMPLE_CHART: OdometerPoint[] = [
    { date: '2024-06-10', km: 32_100, anomaly: false },
    { date: '2025-01-18', km: 47_800, anomaly: false },
    { date: '2025-06-05', km: 61_200, anomaly: false },
    { date: '2025-11-20', km: 58_300, anomaly: true },
    { date: '2026-03-02', km: 71_900, anomaly: false },
    { date: '2026-09-14', km: 86_400, anomaly: false },
];

export const reveal = {
    initial: { opacity: 0, y: 8 },
    whileInView: { opacity: 1, y: 0 },
    viewport: { once: true, margin: '-60px' },
    transition: { duration: 0.25, ease: 'easeOut' },
} as const;

/** Bo'limlarning vertikal ritmi: bo'limlar orasi mobilda ~72px, desktopda ~112px. */
export const sectionY = 'py-9 sm:py-12 lg:py-14';
