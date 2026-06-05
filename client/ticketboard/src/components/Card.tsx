import React, { useCallback } from 'react';
import { TicketCard } from '../types';

interface CardProps {
    ticket: TicketCard;
    onClick: (ticketId: number) => void;
}

const TYPE_ICONS: Record<string, string> = {
    bug: '🐛',
    feature: '✨',
    task: '✅',
    release: '🚀',
    'change-request': '🔄',
};

/**
 * A draggable ticket card.
 */
export const Card: React.FC<CardProps> = ({ ticket, onClick }) => {
    const handleDragStart = useCallback(
        (e: React.DragEvent<HTMLDivElement>) => {
            e.dataTransfer.setData('text/plain', String(ticket.id));
            e.dataTransfer.effectAllowed = 'move';
        },
        [ticket.id]
    );

    const handleClick = useCallback(() => {
        onClick(ticket.id);
    }, [ticket.id, onClick]);

    const typeIcon = TYPE_ICONS[ticket.ticketTypeKey] || '📋';

    return (
        <div
            className={`ticketboard__card ticketboard__card--priority-${ticket.priority}`}
            draggable
            onDragStart={handleDragStart}
            onClick={handleClick}
        >
            <div className="ticketboard__card-summary">{ticket.summary}</div>
            {ticket.assignee && (
                <div className="ticketboard__card-assignee">{ticket.assignee}</div>
            )}
            <div className="ticketboard__card-footer">
                <span className="ticketboard__card-type-icon" title={ticket.ticketType}>
                    {typeIcon}
                </span>
                <span className="ticketboard__card-number">{ticket.ticketNumber}</span>
            </div>
        </div>
    );
};

