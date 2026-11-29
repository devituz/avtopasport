import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { setI18n } from './lib/i18n';
import { installPrintTheme } from './lib/theme';

const appName = 'AvtoPasport';

installPrintTheme();

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.tsx');
        const page = pages[`./Pages/${name}.tsx`];
        if (!page) throw new Error(`Page not found: ${name}`);
        return page() as Promise<never>;
    },
    setup({ el, App, props }) {
        const initial = props.initialPage.props as { locale?: unknown; translations?: unknown };
        setI18n(initial.locale, initial.translations);
        // Komponentdan tashqaridagi t() / formatlovchilar joriy tilni bilsin (til almashtirilgach ham).
        router.on('navigate', (event) => {
            const next = event.detail.page.props as { locale?: unknown; translations?: unknown };
            setI18n(next.locale, next.translations);
        });
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#10b981',
        showSpinner: false,
    },
});
