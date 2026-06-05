import React from 'react';
import { TicketLink } from '../types';

interface LinkSectionProps {
    links: TicketLink[];
}

/**
 * Displays linked tickets (read-only list).
 */
export const LinkSection: React.FC<LinkSectionProps> = ({ links }) => {
    return (
        <div className="tb-section">
            <h4 className="tb-section__title">Linked Tickets ({links.length})</h4>

            {links.length === 0 && (
                <p className="tb-section__empty">No linked tickets.</p>
            )}

            {links.length > 0 && (
                <table className="tb-links__table">
                    <thead>
                        <tr>
                            <th>Type</th>
                            <th>Ticket</th>
                            <th>Summary</th>
                        </tr>
                    </thead>
                    <tbody>
                        {links.map((link) => (
                            <tr key={link.id}>
                                <td className="tb-links__type">{link.linkType}</td>
                                <td className="tb-links__number">{link.targetTicketNumber}</td>
                                <td className="tb-links__summary">{link.targetTicketSummary}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            )}
        </div>
    );
};

