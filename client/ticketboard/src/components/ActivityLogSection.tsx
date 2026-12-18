import React from 'react';
import { t } from '../labels';
import { ActivityLogEntry } from '../types';

interface ActivityLogSectionProps {
    entries: ActivityLogEntry[];
}

/**
 * Displays the activity log for a ticket.
 */
export const ActivityLogSection: React.FC<ActivityLogSectionProps> = ({ entries }) => {
    return (
        <div className="tb-section">
            <h4 className="tb-section__title">{t('ACTIVITY_LOG')} ({entries.length})</h4>

            {entries.length === 0 && (
                <p className="tb-section__empty">{t('NO_ACTIVITY')}</p>
            )}

            {entries.length > 0 && (
                <ul className="tb-activity__list">
                    {entries.map((entry) => (
                        <li key={entry.id} className="tb-activity__item">
                            <div className="tb-activity__main">
                                <span className="tb-activity__author">{entry.author}</span>
                                <span className="tb-activity__message">{entry.message}</span>
                                <span className="tb-activity__date">{entry.created}</span>
                            </div>
                            {(entry.oldValue || entry.newValue) && (
                                <div className="tb-activity__changes">
                                    {entry.oldValue && (
                                        <span className="tb-activity__old">{entry.oldValue}</span>
                                    )}
                                    {entry.oldValue && entry.newValue && (
                                        <span className="tb-activity__arrow">→</span>
                                    )}
                                    {entry.newValue && (
                                        <span className="tb-activity__new">{entry.newValue}</span>
                                    )}
                                </div>
                            )}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

