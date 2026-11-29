import { Link } from '@inertiajs/react';
import { motion } from 'motion/react';
import { ArrowRight, Store } from 'lucide-react';
import { Disclaimer } from '../Disclaimer';
import { Photo } from './Photo';
import { PHOTOS } from './photos';
import { reveal } from './sample';

/** Yakuniy chaqiriq (Toshkent ko'chasi fonda) + halollik ogohlantirishi + suratlar mualliflari. */
export function FinalCta({ garage, workshop }: { garage: string; workshop: string }) {
    return (
        <>
            <section className="bleed relative isolate mt-8 overflow-hidden bg-slate-950 text-white" aria-labelledby="cta-title">
                <Photo photo={PHOTOS.street} sizes="100vw" className="absolute inset-0 -z-20" imgClassName="object-[center_62%]" />
                <div aria-hidden className="absolute inset-0 -z-10 bg-gradient-to-b from-slate-950/85 via-slate-950/70 to-slate-950/60 sm:bg-gradient-to-r sm:from-slate-950/90 sm:via-slate-950/65 sm:to-slate-950/5" />
                <motion.div {...reveal} className="mx-auto max-w-6xl px-4 py-20 sm:px-6 sm:py-28">
                    <h2 id="cta-title" className="max-w-2xl text-3xl font-semibold tracking-tight text-balance sm:text-5xl">
                        Mashinangiz tarixini bugundan yig‘ing
                    </h2>
                    <p className="mt-4 max-w-xl text-lg text-pretty text-slate-200">
                        VIN kiriting. Ustaxona avval qayd etgan tarix bo‘lsa, uni o‘zingizga biriktirasiz — keyingi har bir xizmat shu pasportga yoziladi.
                    </p>
                    <div className="mt-8 flex flex-col gap-3 sm:flex-row">
                        <Link
                            href={garage}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-6 font-medium text-emerald-900 hover:bg-emerald-50 focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-emerald-900 focus-visible:outline-none"
                        >
                            Garajga kirish
                            <ArrowRight className="size-4" aria-hidden />
                        </Link>
                        <a
                            href={workshop}
                            className="inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white/5 px-6 font-medium text-white ring-1 ring-white/40 backdrop-blur-sm hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
                        >
                            <Store className="size-5" aria-hidden />
                            Ustaxona sifatida ulanish
                        </a>
                    </div>
                </motion.div>
            </section>

            <div className="pt-10 pb-0">
                <Disclaimer />
                <details className="group mt-6 text-sm text-slate-500 dark:text-slate-400">
                    <summary className="inline-flex min-h-11 cursor-pointer items-center rounded-lg px-1 hover:text-slate-700 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none dark:hover:text-slate-200">
                        Suratlar: Unsplash · mualliflar
                    </summary>
                    <ul className="mt-2 grid gap-x-6 gap-y-1 px-1 sm:grid-cols-2 lg:grid-cols-4">
                        {Object.values(PHOTOS).map((p) => (
                            <li key={p.name}>
                                <a href={p.url} target="_blank" rel="noopener noreferrer" className="underline-offset-2 hover:underline">
                                    {p.author}
                                </a>
                            </li>
                        ))}
                    </ul>
                </details>
            </div>
        </>
    );
}

export default FinalCta;
