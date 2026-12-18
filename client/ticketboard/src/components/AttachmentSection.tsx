import React, { useState, useCallback, useEffect, useRef } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import { Attachment, ApiResponse } from '../types';

interface AttachmentSectionProps {
    attachments: Attachment[];
    ticketId: number;
    apiUrl: string;
    onUpdated: (attachments: Attachment[]) => void;
    dropTargetRef?: React.RefObject<HTMLElement>;
}

/**
 * Displays file attachments. Files are uploaded by dragging them onto the modal.
 */
export const AttachmentSection: React.FC<AttachmentSectionProps> = ({
    attachments,
    ticketId,
    apiUrl,
    onUpdated,
    dropTargetRef,
}) => {
    const [uploading, setUploading] = useState(false);
    const [dragOver, setDragOver] = useState(false);
    const dragCounter = useRef(0);

    const uploadFiles = useCallback(
        async (files: FileList | File[]) => {
            if (!files || files.length === 0) return;

            setUploading(true);

            try {
                const formData = new FormData();
                formData.append('TicketID', String(ticketId));

                for (let i = 0; i < files.length; i++) {
                    formData.append('Files[]', files[i]);
                }

                const response = await apiFetch(`${apiUrl}/upload-attachment`, {
                    method: 'POST',
                    credentials: 'same-origin',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });
                const data: ApiResponse = await response.json();

                if (data.success && data.attachments) {
                    onUpdated(data.attachments);
                }
            } catch {
                // silent fail
            } finally {
                setUploading(false);
            }
        },
        [apiUrl, ticketId, onUpdated]
    );

    useEffect(() => {
        const target = dropTargetRef?.current;
        if (!target) return;

        const hasFiles = (e: DragEvent) =>
            !!e.dataTransfer && Array.from(e.dataTransfer.types).includes('Files');

        const onDragEnter = (e: DragEvent) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            dragCounter.current += 1;
            setDragOver(true);
        };
        const onDragOver = (e: DragEvent) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy';
        };
        const onDragLeave = (e: DragEvent) => {
            if (!hasFiles(e)) return;
            dragCounter.current = Math.max(0, dragCounter.current - 1);
            if (dragCounter.current === 0) setDragOver(false);
        };
        const onDrop = (e: DragEvent) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            dragCounter.current = 0;
            setDragOver(false);
            const files = e.dataTransfer?.files;
            if (files && files.length > 0) {
                void uploadFiles(files);
            }
        };

        target.addEventListener('dragenter', onDragEnter);
        target.addEventListener('dragover', onDragOver);
        target.addEventListener('dragleave', onDragLeave);
        target.addEventListener('drop', onDrop);
        return () => {
            target.removeEventListener('dragenter', onDragEnter);
            target.removeEventListener('dragover', onDragOver);
            target.removeEventListener('dragleave', onDragLeave);
            target.removeEventListener('drop', onDrop);
        };
    }, [dropTargetRef, uploadFiles]);

    return (
        <div className="tb-section">
            <h4 className="tb-section__title">
                {t('ATTACHMENTS')} ({attachments.length})
                {uploading && <span className="tb-attachments__uploading"> — {t('UPLOADING')}</span>}
            </h4>

            {attachments.length === 0 && !dragOver && (
                <p className="tb-section__empty">
                    {t('NO_ATTACHMENTS')}
                </p>
            )}

            {attachments.length > 0 && (
                <ul className="tb-attachments__list">
                    {attachments.map((file) => (
                        <li key={file.id} className="tb-attachments__item">
                            <a
                                href={file.url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="tb-attachments__link"
                            >
                                <span className="tb-attachments__name">{file.name}</span>
                                <span className="tb-attachments__size">{file.size}</span>
                            </a>
                        </li>
                    ))}
                </ul>
            )}

            {dragOver && (
                <div className="tb-attachments__dropzone">{t('DROP_FILES')}</div>
            )}
        </div>
    );
};

