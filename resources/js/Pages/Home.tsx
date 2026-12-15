import { Head } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { PublicShell } from '../Components/PublicShell';
import { AudienceNav } from '../Components/landing/AudienceNav';
import { FinalCta } from '../Components/landing/FinalCta';
import { Hero } from '../Components/landing/Hero';
import { HowItWorks } from '../Components/landing/HowItWorks';
import { LandingLinks } from '../Components/landing/LandingLinks';
import { PricingSection, type Prices } from '../Components/landing/PricingSection';
import { ProblemSection } from '../Components/landing/ProblemSection';
import { TrustSection } from '../Components/landing/TrustSection';

interface Props {
    links?: { garage: string; login: string; register: string; workshop: string };
    /** Ro'yxatdan o'tmasdan ochiladigan demo xaridor hisoboti (env DEMO_REPORT_URL). null — tugma chiqmaydi. */
    demoReportUrl?: string | null;
    appUrl?: string;
    prices?: Prices;
    supportContact?: string | null;
}

// Meta description va Open Graph teglari global: resources/views/app.blade.php (JS'siz botlar ham ko'radi).
export default function Home({ links, demoReportUrl = null, appUrl, prices = { bank_report: 0, premium: 0 }, supportContact = null }: Props) {
    const garage = links?.garage ?? '/garage';
    const workshop = links?.workshop ?? '/workshop';
    const login = links?.login ?? '/login';
    const demo = demoReportUrl || null;
    const { t } = useT();
    const qrValue = demo ?? appUrl ?? (typeof window !== 'undefined' ? window.location.origin : '');

    return (
        <PublicShell wide className="py-0 sm:py-0">
            <Head title={t('Avtomobil xizmat tarixining raqamli pasporti')} />

            <Hero garage={garage} workshop={workshop} demo={demo} qrValue={qrValue} />
            <AudienceNav />
            <ProblemSection />
            <HowItWorks garage={garage} workshop={workshop} demo={demo} />
            <TrustSection />
            <PricingSection prices={prices} contact={supportContact} />
            <FinalCta garage={garage} workshop={workshop} demo={demo} />
            <LandingLinks garage={garage} workshop={workshop} login={login} demo={demo} />
        </PublicShell>
    );
}
