import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME || 'SIM Klinik';

const appPages = import.meta.glob<{ default: ComponentType }>('./pages/**/*.tsx');
const modulePages = import.meta.glob<{ default: ComponentType }>('../../app/Modules/*/Resources/js/Pages/**/*.tsx');

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: async (name) => {
        if (name.includes('::')) {
            const [moduleName, pagePath] = name.split('::');
            const moduleKey = `../../app/Modules/${moduleName}/Resources/js/Pages/${pagePath}.tsx`;
            const loader = modulePages[moduleKey];

            if (!loader) {
                throw new Error(`Halaman Inertia modul tidak ditemukan: ${moduleKey}`);
            }

            return loader();
        }

        const appKey = `./pages/${name}.tsx`;
        const loader = appPages[appKey];

        if (!loader) {
            throw new Error(`Halaman Inertia tidak ditemukan: ${appKey}`);
        }

        return loader();
    },
    setup({ el, App, props }) {
        const root = createRoot(el);
        root.render(<App {...props} />);
    },
    progress: {
        color: '#0F5C58',
    },
});
