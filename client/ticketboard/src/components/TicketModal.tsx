import React, { useCallback, useEffect, useState } from 'react';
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

/**
 * Modal for editing a ticket's fields, viewing comments, links, and attachments.
 */
export const TicketModal: React.FC<TicketModalProps> = ({ ticketId, apiUrl, onClose, onSaved }) => {
    const [ticket, setTicket] = useState<TicketDetail | null>(null);
    const [priorities, setPriorities] = useState<SelectOption[]>([]);
    const [types, setTypes] = useState<SelectOption[]>([]);
    const [assignees, setAssignees] = useState<SelectOption[]>([]);
    const [comments, setComments] = useState<Comment[]>([]);
    const [links, setLinks] = useState<TicketLink[]>([]);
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

    useEffect(() => {
        const loadDetail = async () => {
            try {
                const response = await fetch(`${apiUrl}/detail?ticketId=${ticketId}`, {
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
                    setLinks(data.links || []);
                    setAttachments(data.attachments || []);
                    setActivityLog(data.activityLog || []);
                } else {
                    setError(data.message || 'Failed to load ticket.');
                }
            } catch {
                setError('Failed to load ticket.');
            } finally {
                setLoading(false);
            }
        };

        loadDetail();
    }, [apiUrl, ticketId]);

    const handleSave = useCallback(async () => {
        setSaving(true);
        setError(null);

        try {
            const formData = new FormData();
            formData.append('TicketID', String(ticketId));
            formData.append('Summary', summary);
            formData.append('Description', description);
            formData.append('Priority', priority);
            formData.append('TicketType', ticketType);
            formData.append('AssigneeID', assigneeId);

            const response = await fetch(`${apiUrl}/update`, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data: UpdateTicketResponse = await response.json();

            if (data.success) {
                onSaved();
            } else {
                setError(data.message || 'Failed to save.');
            }
        } catch {
            setError('Failed to save.');
        } finally {
            setSaving(false);
        }
    }, [apiUrl, ticketId, summary, description, priority, ticketType, assigneeId, onSaved]);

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

    return (
        <div className="ticketboard-modal__backdrop" onClick={handleBackdropClick}>
            <div className="ticketboard-modal">
                <div className="ticketboard-modal__header">
                    <h3 className="ticketboard-modal__title">
                        {ticket ? ticket.ticketNumber : 'Loading…'}
                    </h3>
                    <button
                        className="ticketboard-modal__close"
                        onClick={onClose}
                        type="button"
                        aria-label="Close"
                    >
                        ✕
                    </button>
                </div>

                <div className="ticketboard-modal__body">
                    {loading && <p className="ticketboard-modal__loading">Loading…</p>}

                    {error && <p className="ticketboard-modal__error">{error}</p>}

                    {!loading && ticket && (
                        <>
                            <form
                                className="ticketboard-modal__form"
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    handleSave();
                                }}
                            >
                                <div className="ticketboard-modal__field">
                                    <input
                                        id="tb-summary"
                                        className="ticketboard-modal__summary-input"
                                        type="text"
                                        value={summary}
                                        onChange={(e) => setSummary(e.target.value)}
                                        placeholder="Summary"
                                        required
                                    />
                                </div>

                                <div className="ticketboard-modal__field-row">
                                    <div className="ticketboard-modal__field">
                                        <label htmlFor="tb-type">Type</label>
                                        <CustomSelect
                                            id="tb-type"
                                            options={types.map((o) => ({ value: o.value, label: o.label }))}
                                            value={ticketType}
                                            onChange={(v) => setTicketType(String(v))}
                                        />
                                    </div>

                                    <div className="ticketboard-modal__field">
                                        <label htmlFor="tb-priority">Priority</label>
                                        <CustomSelect
                                            id="tb-priority"
                                            options={priorities.map((o) => ({ value: o.value, label: o.label }))}
                                            value={priority}
                                            onChange={(v) => setPriority(String(v))}
                                        />
                                    </div>

                                    <div className="ticketboard-modal__field">
                                        <label htmlFor="tb-assignee">Assignee</label>
                                        <CustomSelect
                                            id="tb-assignee"
                                            options={[
                                                { value: '', label: '— Unassigned —' },
                                                ...assignees.map((o) => ({ value: o.value, label: o.label })),
                                            ]}
                                            value={assigneeId}
                                            onChange={(v) => setAssigneeId(String(v))}
                                        />
                                    </div>
                                </div>

                                <div className="ticketboard-modal__field">
                                    <label htmlFor="tb-description">Description</label>
                                    <RichTextEditor
                                        id="tb-description"
                                        value={description}
                                        onChange={setDescription}
                                    />
                                </div>
                            </form>

                            <hr className="ticketboard-modal__divider" />

                            <LinkSection links={links} />

                            <AttachmentSection
                                attachments={attachments}
                                ticketId={ticketId}
                                apiUrl={apiUrl}
                                onUpdated={setAttachments}
                            />

                            <CommentSection
                                comments={comments}
                                ticketId={ticketId}
                                apiUrl={apiUrl}
                                onUpdated={setComments}
                            />

                            <ActivityLogSection entries={activityLog} />
                        </>
                    )}
                </div>

                {!loading && ticket && (
                    <div className="ticketboard-modal__footer">
                        <button
                            className="ticketboard-modal__btn ticketboard-modal__btn--cancel"
                            onClick={onClose}
                            type="button"
                        >
                            Cancel
                        </button>
                        <button
                            className="ticketboard-modal__btn ticketboard-modal__btn--save"
                            onClick={handleSave}
                            type="button"
                            disabled={saving}
                        >
                            {saving ? 'Saving…' : 'Save'}
                        </button>
                    </div>
                )}
            </div>
        </div>
    );
};



