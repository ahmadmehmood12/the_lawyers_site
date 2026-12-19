import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';

import { setupAnalytics } from './lib/analytics';

/** The site name saved in Admin, Settings, Branding (rendered into a meta tag by app.blade.php). */
const appName = document.querySelector<HTMLMetaElement>('meta[name="application-name"]')?.content || import.meta.env.VITE_APP_NAME || 'Munsifi';

// Google Analytics (Admin, Settings, Google Analytics): listens before the first page so its view is counted.
setupAnalytics();

createInertiaApp({
    title: (title) => (title ? `${title}, ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.tsx');
        const page = pages[`./Pages/${name}.tsx`];
        if (!page) {
            throw new Error(`Page not found: ${name}`);
        }
        return page() as Promise<never>;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    // Accent from the brand palette (Admin, Settings, Branding), printed on <html> by app.blade.php.
    progress: { color: getComputedStyle(document.documentElement).getPropertyValue('--color-gold-500').trim() || '#b8892b' },
});
