import React, { useEffect, useState } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import { ProjectOption, ProjectsResponse } from '../types';
import { CustomSelect } from './CustomSelect';

interface ProjectFilterProps {
    apiUrl: string;
    selectedProjectId: number;
    onSelect: (projectId: number, projectName: string) => void;
}

/**
 * Project picker shown when no project is pre-configured for the board.
 */
export const ProjectFilter: React.FC<ProjectFilterProps> = ({ apiUrl, selectedProjectId, onSelect }) => {
    const [projects, setProjects] = useState<ProjectOption[]>([]);
    const [loading, setLoading] = useState(true);
    const [authError, setAuthError] = useState(false);

    useEffect(() => {
        const load = async () => {
            try {
                const response = await apiFetch(`${apiUrl}/projects`, {
                    credentials: 'same-origin',
                });

                if (response.status === 403) {
                    const body = await response.text();
                    console.error('[Ticketboard] 403 response body:', body);
                    setAuthError(true);
                    return;
                }

                const data: ProjectsResponse = await response.json();

                if (data.success) {
                    setProjects(data.projects);

                    if (!selectedProjectId && data.projects.length > 0) {
                        const first = data.projects[0];
                        onSelect(first.id, first.name);
                    }
                }
            } catch {
                // silent
            } finally {
                setLoading(false);
            }
        };

        load();
    }, [apiUrl]);

    if (authError) {
        const [before, after = ''] = t('LOGIN_REQUIRED').split('{login}');

        return (
            <div className="ticketboard--error">
                {before}<a href="/Security/login">{t('LOGIN_LINK')}</a>{after}
            </div>
        );
    }

    if (loading || projects.length === 0) {
        return null;
    }

    const options = projects.map((p) => ({
        value: p.id,
        label: `${p.name} [${p.key}]`,
    }));

    return (
        <div className="ticketboard__filter">
            <CustomSelect
                id="tb-project-filter"
                options={options}
                value={selectedProjectId}
                onChange={(val) => {
                    const id = Number(val);
                    const project = projects.find((p) => p.id === id);
                    onSelect(id, project?.name ?? '');
                }}
            />
        </div>
    );
};

