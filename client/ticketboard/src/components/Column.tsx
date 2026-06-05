import React, { useCallback } from 'react';
import { BoardColumn } from '../types';
import { Card } from './Card';

interface ColumnProps {
    column: BoardColumn;
    onDrop: (ticketId: number, newStatus: string) => void;
    onCardClick: (ticketId: number) => void;
}

/**
 * A single column in the ticketboard representing a status.
 */
export const Column: React.FC<ColumnProps> = ({ column, onDrop, onCardClick }) => {
    const handleDragOver = useCallback((e: React.DragEvent<HTMLDivElement>) => {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
    }, []);

    const handleDrop = useCallback(
        (e: React.DragEvent<HTMLDivElement>) => {
            e.preventDefault();
            const ticketId = parseInt(e.dataTransfer.getData('text/plain'), 10);

            if (ticketId) {
                onDrop(ticketId, column.key);
            }
        },
        [column.key, onDrop]
    );

    return (
        <div className="ticketboard__column">
            <div className="ticketboard__column-header">
                <span className="ticketboard__column-title">{column.label}</span>
                <span className="ticketboard__column-count">{column.tickets.length}</span>
            </div>
            <div
                className="ticketboard__column-body"
                onDragOver={handleDragOver}
                onDrop={handleDrop}
            >
                {column.tickets.map((ticket) => (
                    <Card key={ticket.id} ticket={ticket} onClick={onCardClick} />
                ))}
            </div>
        </div>
    );
};

