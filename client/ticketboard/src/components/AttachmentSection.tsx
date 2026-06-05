import React, { useState, useCallback, useRef } from 'react';
import { Attachment, ApiResponse } from '../types';

interface AttachmentSectionProps {
    attachments: Attachment[];
    ticketId: number;
    apiUrl: string;
    onUpdated: (attachments: Attachment[]) => void;
}

/**
 * Displays file attachments with upload, view, and download.
 */
export const AttachmentSection: React.FC<AttachmentSectionProps> = ({
    attachments,
    ticketId,
    apiUrl,
    onUpdated,
}) => {
    const [uploading, setUploading] = useState(false);
    const fileInputRef = useRef<HTMLInputElement>(null);

    const handleUpload = useCallback(
        async (e: React.ChangeEvent<HTMLInputElement>) => {
            const files = e.target.files;
            if (!files || files.length === 0) return;

            setUploading(true);

            try {
                const formData = new FormData();
                formData.append('TicketID', String(ticketId));

                for (let i = 0; i < files.length; i++) {
                    formData.append('Files[]', files[i]);
                }

                const response = await fetch(`${apiUrl}/upload-attachment`, {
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
                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }
            }
        },
        [apiUrl, ticketId, onUpdated]
    );

    return (
        <div className="tb-section">
            <h4 className="tb-section__title">Attachments ({attachments.length})</h4>

            {attachments.length === 0 && (
                <p className="tb-section__empty">No attachments.</p>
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

            <div className="tb-attachments__upload">
                <label className="ticketboard-modal__btn ticketboard-modal__btn--cancel">
                    {uploading ? 'Uploading…' : 'Upload file'}
                    <input
                        ref={fileInputRef}
                        type="file"
                        multiple
                        onChange={handleUpload}
                        disabled={uploading}
                        style={{ display: 'none' }}
                    />
                </label>
            </div>
        </div>
    );
};

