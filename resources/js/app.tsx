import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { installPrintTheme } from './lib/theme';

const appName = 'AvtoPasport';

installPrintTheme();

createInertiaApp({
    title: (title) => (title ? `${title} — ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.tsx');
        const page = pages[`./Pages/${name}.tsx`];
        if (!page) throw new Error(`Sahifa topilmadi: ${name}`);
        return page() as Promise<never>;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#10b981',
        showSpinner: false,
    },
});
