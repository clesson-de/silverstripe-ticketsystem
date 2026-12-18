import React, { useCallback, useEffect, useRef, useState } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import {
    ApiResponse,
    SelectOption,
    TicketLink,
    TicketSearchResponse,
    TicketSuggestion,
} from '../types';

interface LinkSectionProps {
    links: TicketLink[];
    linkTypes: SelectOption[];
    ticketId: number;
    apiUrl: string;
    onUpdated: (links: TicketLink[]) => void;
}

/**
 * Displays linked tickets and lets the user add/remove links via autocomplete.
 */
export const LinkSection: React.FC<LinkSectionProps> = ({
    links,
    linkTypes,
    ticketId,
    apiUrl,
    onUpdated,
}) => {
    const [query, setQuery] = useState('');
    const [suggestions, setSuggestions] = useState<TicketSuggestion[]>([]);
    const [searching, setSearching] = useState(false);
    const [showSuggestions, setShowSuggestions] = useState(false);
    const [linkType, setLinkType] = useState<string>(
        linkTypes[0]?.value ?? 'relates_to'
    );
    const wrapperRef = useRef<HTMLDivElement>(null);
    const debounceRef = useRef<number | null>(null);

    useEffect(() => {
        if (linkTypes.length > 0 && !linkTypes.find((type) => type.value === linkType)) {
            setLinkType(linkTypes[0].value);
        }
    }, [linkTypes, linkType]);

    // Debounced fetch of suggestions
    useEffect(() => {
        if (debounceRef.current !== null) {
            window.clearTimeout(debounceRef.current);
        }

        if (query.trim().length < 2) {
            setSuggestions([]);
            return;
        }

        debounceRef.current = window.setTimeout(async () => {
            setSearching(true);
            try {
                const response = await apiFetch(
                    `${apiUrl}/search-tickets?q=${encodeURIComponent(query)}&excludeId=${ticketId}`,
                    { credentials: 'same-origin' }
                );
                const data: TicketSearchResponse = await response.json();
                if (data.success) {
                    setSuggestions(data.results);
                }
            } catch {
                // silent fail
            } finally {
                setSearching(false);
            }
        }, 200);

        return () => {
            if (debounceRef.current !== null) {
                window.clearTimeout(debounceRef.current);
            }
        };
    }, [query, apiUrl, ticketId]);

    // Close suggestions on outside click
    useEffect(() => {
        const handler = (e: MouseEvent) => {
            if (
                wrapperRef.current &&
                !wrapperRef.current.contains(e.target as Node)
            ) {
                setShowSuggestions(false);
            }
        };
        document.addEventListener('mousedown', handler);
        return () => document.removeEventListener('mousedown', handler);
    }, []);

    const addLink = useCallback(
        async (targetId: number) => {
            const formData = new FormData();
            formData.append('TicketID', String(ticketId));
            formData.append('TargetTicketID', String(targetId));
            formData.append('LinkType', linkType);

            try {
                const response = await apiFetch(`${apiUrl}/add-link`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data: ApiResponse = await response.json();
                if (data.success && data.links) {
                    onUpdated(data.links);
                    setQuery('');
                    setSuggestions([]);
                    setShowSuggestions(false);
                }
            } catch {
                // silent fail
            }
        },
        [apiUrl, ticketId, linkType, onUpdated]
    );

    const removeLink = useCallback(
        async (linkId: number) => {
            const formData = new FormData();
            formData.append('TicketID', String(ticketId));
            formData.append('LinkID', String(linkId));

            try {
                const response = await apiFetch(`${apiUrl}/remove-link`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data: ApiResponse = await response.json();
                if (data.success && data.links) {
                    onUpdated(data.links);
                }
            } catch {
                // silent fail
            }
        },
        [apiUrl, ticketId, onUpdated]
    );

    return (
        <div className="tb-section">
            <h4 className="tb-section__title">{t('LINKED_TICKETS')} ({links.length})</h4>

            {links.length === 0 && (
                <p className="tb-section__empty">{t('NO_LINKS')}</p>
            )}

            {links.length > 0 && (
                <ul className="tb-links__list">
                    {links.map((link) => (
                        <li key={link.id} className="tb-links__item">
                            <a
                                href="#"
                                className="tb-links__link"
                                onClick={(e) => e.preventDefault()}
                                title={`${link.linkType} ${link.targetTicketNumber} — ${link.targetTicketSummary}`}
                            >
                                <span className="tb-links__link-type">{link.linkType}</span>
                                <span className="tb-links__link-number">{link.targetTicketNumber}</span>
                                <span className="tb-links__link-summary">{link.targetTicketSummary}</span>
                            </a>
                            <button
                                type="button"
                                className="tb-links__remove"
                                onClick={() => void removeLink(link.id)}
                                aria-label={t('REMOVE_LINK')}
                                title={t('REMOVE_LINK')}
                            >
                                ✕
                            </button>
                        </li>
                    ))}
                </ul>
            )}

            <div ref={wrapperRef} className="tb-links__add">
                <select
                    className="tb-links__type-select"
                    value={linkType}
                    onChange={(e) => setLinkType(e.target.value)}
                >
                    {linkTypes.map((type) => (
                        <option key={type.value} value={type.value}>
                            {type.label}
                        </option>
                    ))}
                </select>

                <div className="tb-links__autocomplete">
                    <input
                        type="text"
                        className="tb-links__search-input"
                        placeholder={t('LINK_PLACEHOLDER')}
                        value={query}
                        onChange={(e) => {
                            setQuery(e.target.value);
                            setShowSuggestions(true);
                        }}
                        onFocus={() => setShowSuggestions(true)}
                    />
                    {searching && (
                        <span className="tb-links__searching">{t('SEARCHING')}</span>
                    )}

                    {showSuggestions && suggestions.length > 0 && (
                        <ul className="tb-links__suggestions">
                            {suggestions.map((s) => (
                                <li
                                    key={s.id}
                                    className="tb-links__suggestion"
                                    onMouseDown={(e) => {
                                        e.preventDefault();
                                        void addLink(s.id);
                                    }}
                                >
                                    <span className="tb-links__suggestion-number">
                                        {s.ticketNumber}
                                    </span>
                                    <span className="tb-links__suggestion-summary">
                                        {s.summary}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}

                    {showSuggestions &&
                        !searching &&
                        query.trim().length >= 2 &&
                        suggestions.length === 0 && (
                            <ul className="tb-links__suggestions">
                                <li className="tb-links__suggestion tb-links__suggestion--empty">
                                    {t('NO_RESULTS')}
                                </li>
                            </ul>
                        )}
                </div>
            </div>
        </div>
    );
};

