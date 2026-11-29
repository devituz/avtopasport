import { Head } from '@inertiajs/react';
import { PublicShell } from '../Components/PublicShell';
import { FinalCta } from '../Components/landing/FinalCta';
import { Hero } from '../Components/landing/Hero';
import { HowItWorks } from '../Components/landing/HowItWorks';
import { ProblemSection } from '../Components/landing/ProblemSection';
import { TrustSection } from '../Components/landing/TrustSection';

interface Props {
    links?: { garage: string; login: string; register: string; workshop: string };
}

export default function Home({ links }: Props) {
    const garage = links?.garage ?? '/garage';
    const workshop = links?.workshop ?? '/workshop';

    return (
        <PublicShell wide className="py-0 sm:py-0">
            <Head title="Avtomobil xizmat tarixining raqamli pasporti">
                <meta
                    name="description"
                    content="AvtoPasport — ustaxonalar qayd etgan, o‘zgartirib bo‘lmaydigan avtomobil xizmat tarixi. Egasi ruxsati bilan xaridorga ko‘rsatiladi."
                />
            </Head>

            <Hero garage={garage} workshop={workshop} />
            <ProblemSection />
            <HowItWorks garage={garage} workshop={workshop} />
            <TrustSection />
            <FinalCta garage={garage} workshop={workshop} />
        </PublicShell>
    );
}
