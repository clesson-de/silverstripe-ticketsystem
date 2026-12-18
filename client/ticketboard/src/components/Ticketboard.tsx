import React, { useEffect, useState, useCallback } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import { BoardColumn, BoardDataResponse, MoveTicketResponse, TicketCard } from '../types';
import { Column } from './Column';
import { TicketModal } from './TicketModal';
import { ProjectFilter } from './ProjectFilter';

interface TicketboardProps {
    apiUrl: string;
    projectId: number;
}

/**
 * Main Ticketboard component — renders a Kanban-style board with drag & drop.
 * When no projectId is pre-configured, a project picker is shown first.
 */
export const Ticketboard: React.FC<TicketboardProps> = ({ apiUrl, projectId: initialProjectId }) => {
    const [activeProjectId, setActiveProjectId] = useState<number>(initialProjectId);
    const [activeProjectName, setActiveProjectName] = useState<string>('');
    const [columns, setColumns] = useState<BoardColumn[]>([]);
    const [loading, setLoading] = useState<boolean>(false);
    const [error, setError] = useState<string | null>(null);
    const [editingTicketId, setEditingTicketId] = useState<number | null>(null);

    const loadData = useCallback(async () => {
        if (activeProjectId <= 0) {
            return;
        }

        setLoading(true);
        setError(null);

        try {
            const url = `${apiUrl}/load?projectId=${activeProjectId}`;
            const response = await apiFetch(url, {
                credentials: 'same-origin',
            });
            const data: BoardDataResponse = await response.json();

            if (data.success) {
                setColumns(data.columns);
            } else {
                setError(t('LOAD_BOARD_FAILED'));
            }
        } catch {
            setError(t('LOAD_BOARD_FAILED'));
        } finally {
            setLoading(false);
        }
    }, [apiUrl, activeProjectId]);

    useEffect(() => {
        loadData();
    }, [loadData]);

    const handleDrop = useCallback(
        async (ticketId: number, newStatus: string) => {
            setColumns((prev) =>
                prev.map((col) => {
                    const ticket = prev
                        .flatMap((c: BoardColumn) => c.tickets)
                        .find((card: TicketCard) => card.id === ticketId);

                    if (!ticket) {
                        return col;
                    }

                    const filtered = col.tickets.filter((card) => card.id !== ticketId);

                    if (col.key === newStatus) {
                        return { ...col, tickets: [...filtered, { ...ticket, status: newStatus }] };
                    }

                    return { ...col, tickets: filtered };
                })
            );

            try {
                const formData = new FormData();
                formData.append('TicketID', String(ticketId));
                formData.append('NewStatus', newStatus);

                const response = await apiFetch(`${apiUrl}/move`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data: MoveTicketResponse = await response.json();

                if (!data.success) {
                    loadData();
                }
            } catch {
                loadData();
            }
        },
        [apiUrl, loadData]
    );

    const handleCardClick = useCallback((ticketId: number) => {
        setEditingTicketId(ticketId);
    }, []);

    const handleModalClose = useCallback(() => {
        setEditingTicketId(null);
    }, []);

    const handleModalSaved = useCallback(() => {
        loadData();
    }, [loadData]);

    const handleProjectSelect = useCallback((id: number, name: string) => {
        setActiveProjectId(id);
        setActiveProjectName(name);
        setColumns([]);
    }, []);

    const showProjectFilter = initialProjectId <= 0;

    return (
        <div className="ticketboard">
            {showProjectFilter && (
                <ProjectFilter
                    apiUrl={apiUrl}
                    selectedProjectId={activeProjectId}
                    onSelect={handleProjectSelect}
                />
            )}

            {activeProjectId > 0 && (
                <>

                    {loading && (
                        <div className="ticketboard ticketboard--loading">{t('LOADING')}</div>
                    )}

                    {error && (
                        <div className="ticketboard ticketboard--error">{error}</div>
                    )}

                    {!loading && !error && (
                        <div className="ticketboard__columns">
                            {columns.map((column) => (
                                <Column
                                    key={column.key}
                                    column={column}
                                    onDrop={handleDrop}
                                    onCardClick={handleCardClick}
                                />
                            ))}
                        </div>
                    )}
                </>
            )}

            {activeProjectId <= 0 && !showProjectFilter && (
                <div className="ticketboard ticketboard--error">{t('NO_PROJECT')}</div>
            )}

            {editingTicketId !== null && (
                <TicketModal
                    ticketId={editingTicketId}
                    apiUrl={apiUrl}
                    onClose={handleModalClose}
                    onSaved={handleModalSaved}
                />
            )}
        </div>
    );
};


