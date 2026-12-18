import React, { useCallback, useEffect, useRef, useState } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import {
    ActivityLogEntry,
    Attachment,
    Comment,
    SelectOption,
    TicketDetail,
    TicketDetailResponse,
    TicketLink,
    UpdateTicketResponse,
} from '../types';
import { RichTextEditor } from './RichTextEditor';
import { CommentSection } from './CommentSection';
import { LinkSection } from './LinkSection';
import { AttachmentSection } from './AttachmentSection';
import { ActivityLogSection } from './ActivityLogSection';
import { CustomSelect } from './CustomSelect';

interface TicketModalProps {
    ticketId: number;
    apiUrl: string;
    onClose: () => void;
    onSaved: () => void;
}

interface DraftFields {
    summary?: string;
    description?: string;
    priority?: string;
    ticketType?: string;
    assigneeId?: string;
}

/**
 * Modal for editing a ticket's fields, viewing comments, links, and attachments.
 * Fields render as plain text and become editable on click. Autosaves on blur.
 */
export const TicketModal: React.FC<TicketModalProps> = ({ ticketId, apiUrl, onClose, onSaved }) => {
    const [ticket, setTicket] = useState<TicketDetail | null>(null);
    const [priorities, setPriorities] = useState<SelectOption[]>([]);
    const [types, setTypes] = useState<SelectOption[]>([]);
    const [assignees, setAssignees] = useState<SelectOption[]>([]);
    const [comments, setComments] = useState<Comment[]>([]);
    const [hasCustomers, setHasCustomers] = useState(false);
    const [links, setLinks] = useState<TicketLink[]>([]);
    const [linkTypes, setLinkTypes] = useState<SelectOption[]>([]);
    const [attachments, setAttachments] = useState<Attachment[]>([]);
    const [activityLog, setActivityLog] = useState<ActivityLogEntry[]>([]);
    const [loading, setLoading] = useState<boolean>(true);
    const [saving, setSaving] = useState<boolean>(false);
    const [error, setError] = useState<string | null>(null);

    // Form state
    const [summary, setSummary] = useState('');
    const [description, setDescription] = useState('');
    const [priority, setPriority] = useState('');
    const [ticketType, setTicketType] = useState('');
    const [assigneeId, setAssigneeId] = useState('');

    // Edit-in-place state
    const [editingSummary, setEditingSummary] = useState(false);
    const [editingDescription, setEditingDescription] = useState(false);
    const [activeTab, setActiveTab] = useState<'comments' | 'activity'>('comments');

    const summaryInputRef = useRef<HTMLInputElement>(null);
    const descriptionWrapperRef = useRef<HTMLDivElement>(null);
    const modalRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const loadDetail = async () => {
            try {
                const response = await apiFetch(`${apiUrl}/detail?ticketId=${ticketId}`, {
                    credentials: 'same-origin',
                });
                const data: TicketDetailResponse = await response.json();

                if (data.success && data.ticket) {
                    setTicket(data.ticket);
                    setSummary(data.ticket.summary);
                    setDescription(data.ticket.description);
                    setPriority(data.ticket.priority);
                    setTicketType(data.ticket.ticketType);
                    setAssigneeId(String(data.ticket.assigneeId || ''));
                    setPriorities(data.priorities || []);
                    setTypes(data.types || []);
                    setAssignees(data.assignees || []);
                    setComments(data.comments || []);
                    setHasCustomers(Boolean(data.hasCustomers));
                    setLinks(data.links || []);
                    setLinkTypes(data.linkTypes || []);
                    setAttachments(data.attachments || []);
                    setActivityLog(data.activityLog || []);
                } else {
                    setError(data.message || t('LOAD_TICKET_FAILED'));
                }
            } catch {
                setError(t('LOAD_TICKET_FAILED'));
            } finally {
                setLoading(false);
            }
        };

        loadDetail();
    }, [apiUrl, ticketId]);

    useEffect(() => {
        if (editingSummary && summaryInputRef.current) {
            summaryInputRef.current.focus();
            summaryInputRef.current.select();
        }
    }, [editingSummary]);

    const persist = useCallback(
        async (overrides: DraftFields = {}) => {
            setSaving(true);
            setError(null);

            try {
                const formData = new FormData();
                formData.append('TicketID', String(ticketId));
                formData.append('Summary', overrides.summary ?? summary);
                formData.append('Description', overrides.description ?? description);
                formData.append('Priority', overrides.priority ?? priority);
                formData.append('TicketType', overrides.ticketType ?? ticketType);
                formData.append('AssigneeID', overrides.assigneeId ?? assigneeId);

                const response = await apiFetch(`${apiUrl}/update`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data: UpdateTicketResponse = await response.json();

                if (data.success) {
                    onSaved();
                } else {
                    setError(data.message || t('SAVE_FAILED'));
                }
            } catch {
                setError(t('SAVE_FAILED'));
            } finally {
                setSaving(false);
            }
        },
        [apiUrl, ticketId, summary, description, priority, ticketType, assigneeId, onSaved]
    );

    const handleBackdropClick = useCallback(
        (e: React.MouseEvent<HTMLDivElement>) => {
            if (e.target === e.currentTarget) {
                onClose();
            }
        },
        [onClose]
    );

    const handleKeyDown = useCallback(
        (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                onClose();
            }
        },
        [onClose]
    );

    useEffect(() => {
        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, [handleKeyDown]);

    // Close description editor on outside click
    useEffect(() => {
        if (!editingDescription) {
            return;
        }

        const handler = (e: MouseEvent) => {
            if (
                descriptionWrapperRef.current &&
                !descriptionWrapperRef.current.contains(e.target as Node)
            ) {
                setEditingDescription(false);
                void persist();
            }
        };

        document.addEventListener('mousedown', handler);
        return () => document.removeEventListener('mousedown', handler);
    }, [editingDescription, persist]);

    return (
        <div className="ticketboard-modal__backdrop" onClick={handleBackdropClick}>
            <div ref={modalRef} className="ticketboard-modal ticketboard-modal--inline">
                <div className="ticketboard-modal__header">
                    <h3 className="ticketboard-modal__title">
                        {ticket ? ticket.ticketNumber : t('LOADING')}
                    </h3>
                    {saving && <span className="ticketboard-modal__saving">{t('SAVING')}</span>}
                    <button
                        className="ticketboard-modal__close"
                        onClick={onClose}
                        type="button"
                        aria-label={t('CLOSE')}
                    >
                        ✕
                    </button>
                </div>

                <div className="ticketboard-modal__body">
                    {loading && <p className="ticketboard-modal__loading">{t('LOADING')}</p>}

                    {error && <p className="ticketboard-modal__error">{error}</p>}

                    {!loading && ticket && (
                        <>
                            <div className="ticketboard-modal__inline-form">
                                {/* Summary — single click to edit */}
                                <div className="ticketboard-modal__inline-field ticketboard-modal__inline-field--summary">
                                    {editingSummary ? (
                                        <input
                                            ref={summaryInputRef}
                                            className="ticketboard-modal__inline-input ticketboard-modal__inline-input--summary"
                                            type="text"
                                            value={summary}
                                            onChange={(e) => setSummary(e.target.value)}
                                            onBlur={() => {
                                                setEditingSummary(false);
                                                void persist();
                                            }}
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter') {
                                                    e.currentTarget.blur();
                                                } else if (e.key === 'Escape') {
                                                    setSummary(ticket.summary);
                                                    setEditingSummary(false);
                                                }
                                            }}
                                        />
                                    ) : (
                                        <h2
                                            className="ticketboard-modal__inline-value ticketboard-modal__inline-value--summary"
                                            onClick={() => setEditingSummary(true)}
                                            title={t('EDIT_SUMMARY_HINT')}
                                        >
                                            {summary || (
                                                <span className="ticketboard-modal__inline-placeholder">
                                                    {t('NO_SUMMARY')}
                                                </span>
                                            )}
                                        </h2>
                                    )}
                                </div>

                                {/* Meta row — Type / Priority / Assignee */}
                                <div className="ticketboard-modal__inline-meta">
                                    <div className="ticketboard-modal__inline-field">
                                        <span className="ticketboard-modal__inline-label">{t('TYPE')}</span>
                                        <CustomSelect
                                            className="ticketboard-modal__inline-select"
                                            options={types.map((o) => ({ value: o.value, label: o.label }))}
                                            value={ticketType}
                                            onChange={(v) => {
                                                const next = String(v);
                                                setTicketType(next);
                                                void persist({ ticketType: next });
                                            }}
                                        />
                                    </div>

                                    <div className="ticketboard-modal__inline-field">
                                        <span className="ticketboard-modal__inline-label">{t('PRIORITY')}</span>
                                        <CustomSelect
                                            className="ticketboard-modal__inline-select"
                                            options={priorities.map((o) => ({ value: o.value, label: o.label }))}
                                            value={priority}
                                            onChange={(v) => {
                                                const next = String(v);
                                                setPriority(next);
                                                void persist({ priority: next });
                                            }}
                                        />
                                    </div>

                                    <div className="ticketboard-modal__inline-field">
                                        <span className="ticketboard-modal__inline-label">{t('ASSIGNEE')}</span>
                                        <CustomSelect
                                            className="ticketboard-modal__inline-select"
                                            options={[
                                                { value: '', label: t('UNASSIGNED') },
                                                ...assignees.map((o) => ({ value: o.value, label: o.label })),
                                            ]}
                                            value={assigneeId}
                                            onChange={(v) => {
                                                const next = String(v);
                                                setAssigneeId(next);
                                                void persist({ assigneeId: next });
                                            }}
                                        />
                                    </div>
                                </div>

                                {/* Description — double click to edit */}
                                <div
                                    ref={descriptionWrapperRef}
                                    className="ticketboard-modal__inline-field ticketboard-modal__inline-field--description"
                                >
                                    <span className="ticketboard-modal__inline-label">{t('DESCRIPTION')}</span>
                                    {editingDescription ? (
                                        <RichTextEditor
                                            value={description}
                                            onChange={setDescription}
                                        />
                                    ) : description ? (
                                        <div
                                            key="description"
                                            className="ticketboard-modal__inline-value ticketboard-modal__inline-value--description"
                                            onDoubleClick={() => setEditingDescription(true)}
                                            title={t('EDIT_DESCRIPTION_HINT')}
                                            dangerouslySetInnerHTML={{ __html: description }}
                                        />
                                    ) : (
                                        <div
                                            key="placeholder"
                                            className="ticketboard-modal__inline-value ticketboard-modal__inline-value--description"
                                            onDoubleClick={() => setEditingDescription(true)}
                                            title={t('EDIT_DESCRIPTION_HINT')}
                                        >
                                            <span className="ticketboard-modal__inline-placeholder">
                                                {t('NO_DESCRIPTION')}
                                            </span>
                                        </div>
                                    )}
                                </div>
                            </div>

                            <hr className="ticketboard-modal__divider" />

                            <LinkSection
                                links={links}
                                linkTypes={linkTypes}
                                ticketId={ticketId}
                                apiUrl={apiUrl}
                                onUpdated={setLinks}
                            />

                            <AttachmentSection
                                attachments={attachments}
                                ticketId={ticketId}
                                apiUrl={apiUrl}
                                onUpdated={setAttachments}
                                dropTargetRef={modalRef}
                            />

                            <div className="tb-tabs">
                                <div className="tb-tabs__nav" role="tablist">
                                    <button
                                        type="button"
                                        role="tab"
                                        className={`tb-tabs__tab${activeTab === 'comments' ? ' tb-tabs__tab--active' : ''}`}
                                        aria-selected={activeTab === 'comments'}
                                        onClick={() => setActiveTab('comments')}
                                    >
                                        {t('COMMENTS')} ({comments.length})
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        className={`tb-tabs__tab${activeTab === 'activity' ? ' tb-tabs__tab--active' : ''}`}
                                        aria-selected={activeTab === 'activity'}
                                        onClick={() => setActiveTab('activity')}
                                    >
                                        {t('HISTORY')} ({activityLog.length})
                                    </button>
                                </div>

                                <div className="tb-tabs__panel" role="tabpanel">
                                    {activeTab === 'comments' && (
                                        <CommentSection
                                            comments={comments}
                                            hasCustomers={hasCustomers}
                                            ticketId={ticketId}
                                            apiUrl={apiUrl}
                                            onUpdated={setComments}
                                        />
                                    )}
                                    {activeTab === 'activity' && (
                                        <ActivityLogSection entries={activityLog} />
                                    )}
                                </div>
                            </div>
                        </>
                    )}
                </div>
            </div>
        </div>
    );
};
