import React from 'react';
import { createRoot } from 'react-dom/client';
import { setLocale } from './api';
import { Ticketboard } from './components/Ticketboard';
import { setLabels } from './labels';

/**
 * Initializes all Ticketboard instances found on the page.
 */
function initTicketboards(): void {
    const containers = document.querySelectorAll<HTMLElement>('[data-ticketboard]');
    console.log('[Ticketboard] init — containers found:', containers.length);

    containers.forEach((container) => {
        if (container.dataset.ticketboardInitialized) {
            return;
        }
        container.dataset.ticketboardInitialized = 'true';

        setLabels(container.dataset.labels);
        setLocale(container.dataset.locale);

        const apiUrl = container.dataset.apiUrl ?? '';
        const projectId = parseInt(container.dataset.projectId ?? '0', 10);

        const root = createRoot(container);
        root.render(<Ticketboard apiUrl={apiUrl} projectId={projectId} />);
    });
}

// If the DOM is already ready (script loaded at bottom of body), run immediately.
// Otherwise wait for DOMContentLoaded.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initTicketboards);
} else {
    initTicketboards();
}

