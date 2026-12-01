import './bootstrap';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

const nomApplication = import.meta.env.VITE_APP_NAME || 'Tahiry';

createInertiaApp({
    title: (titre) => (titre ? `${titre} · ${nomApplication}` : nomApplication),
    resolve: (nom) => {
        const pages = import.meta.glob('./Pages/**/*.jsx', { eager: true });
        const page = pages[`./Pages/${nom}.jsx`];
        if (!page) {
            throw new Error(`Page Inertia introuvable : ${nom}`);
        }
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: {
        color: '#0f766e',
    },
});
