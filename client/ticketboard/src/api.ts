let locale = '';

/**
 * Sets the locale of the page, so the API answers in the same language.
 */
export function setLocale(value: string | undefined): void {
    locale = value ?? '';
}

/**
 * Sends a request to the ticketboard API with the session and the locale of the page.
 */
export function apiFetch(url: string, init: RequestInit = {}): Promise<Response> {
    const headers = new Headers(init.headers);
    if (locale) {
        headers.set('X-Ticketboard-Locale', locale);
    }

    return fetch(url, { credentials: 'same-origin', ...init, headers });
}
