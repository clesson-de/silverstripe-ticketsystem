import React, { useState, useCallback } from 'react';
import { apiFetch } from '../api';
import { t } from '../labels';
import { Comment, ApiResponse } from '../types';

interface CommentSectionProps {
    comments: Comment[];
    ticketId: number;
    apiUrl: string;
    onUpdated: (comments: Comment[]) => void;
}

interface CommentItemProps {
    comment: Comment;
    ticketId: number;
    apiUrl: string;
    depth: number;
    onUpdated: (comments: Comment[]) => void;
}

/**
 * Renders a single comment with nested replies and a reply form.
 */
const CommentItem: React.FC<CommentItemProps> = ({ comment, ticketId, apiUrl, depth, onUpdated }) => {
    const [replying, setReplying] = useState(false);
    const [replyText, setReplyText] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleSubmitReply = useCallback(async () => {
        if (!replyText.trim()) return;
        setSubmitting(true);

        try {
            const formData = new FormData();
            formData.append('TicketID', String(ticketId));
            formData.append('Comment', replyText);
            formData.append('ParentCommentID', String(comment.id));

            const response = await apiFetch(`${apiUrl}/add-comment`, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data: ApiResponse = await response.json();

            if (data.success && data.comments) {
                onUpdated(data.comments);
                setReplyText('');
                setReplying(false);
            }
        } catch {
            // silent fail
        } finally {
            setSubmitting(false);
        }
    }, [apiUrl, ticketId, comment.id, replyText, onUpdated]);

    return (
        <div className={`tb-comment ${depth > 0 ? 'tb-comment--nested' : ''}`}>
            <div className="tb-comment__header">
                <span className="tb-comment__author">{comment.author}</span>
                <span className="tb-comment__date">{comment.created}</span>
            </div>
            <div className="tb-comment__body">{comment.comment}</div>
            <div className="tb-comment__actions">
                {depth < 3 && (
                    <button
                        type="button"
                        className="tb-comment__reply-btn"
                        onClick={() => setReplying(!replying)}
                    >
                        {replying ? t('CANCEL') : t('REPLY')}
                    </button>
                )}
            </div>

            {replying && (
                <div className="tb-comment__reply-form">
                    <textarea
                        value={replyText}
                        onChange={(e) => setReplyText(e.target.value)}
                        placeholder={t('REPLY_PLACEHOLDER')}
                        rows={3}
                    />
                    <button
                        type="button"
                        className="ticketboard-modal__btn ticketboard-modal__btn--save"
                        onClick={handleSubmitReply}
                        disabled={submitting || !replyText.trim()}
                    >
                        {submitting ? t('SENDING') : t('SEND')}
                    </button>
                </div>
            )}

            {comment.replies.length > 0 && (
                <div className="tb-comment__replies">
                    {comment.replies.map((reply) => (
                        <CommentItem
                            key={reply.id}
                            comment={reply}
                            ticketId={ticketId}
                            apiUrl={apiUrl}
                            depth={depth + 1}
                            onUpdated={onUpdated}
                        />
                    ))}
                </div>
            )}
        </div>
    );
};

/**
 * Comment section with hierarchical display and new comment form.
 */
export const CommentSection: React.FC<CommentSectionProps> = ({ comments, ticketId, apiUrl, onUpdated }) => {
    const [newComment, setNewComment] = useState('');
    const [submitting, setSubmitting] = useState(false);

    const handleSubmit = useCallback(async () => {
        if (!newComment.trim()) return;
        setSubmitting(true);

        try {
            const formData = new FormData();
            formData.append('TicketID', String(ticketId));
            formData.append('Comment', newComment);

            const response = await apiFetch(`${apiUrl}/add-comment`, {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const data: ApiResponse = await response.json();

            if (data.success && data.comments) {
                onUpdated(data.comments);
                setNewComment('');
            }
        } catch {
            // silent fail
        } finally {
            setSubmitting(false);
        }
    }, [apiUrl, ticketId, newComment, onUpdated]);

    return (
        <div className="tb-section">
            <h4 className="tb-section__title">{t('COMMENTS')} ({comments.length})</h4>

            <div className="tb-comments">
                {comments.length === 0 && (
                    <p className="tb-section__empty">{t('NO_COMMENTS')}</p>
                )}
                {comments.map((comment) => (
                    <CommentItem
                        key={comment.id}
                        comment={comment}
                        ticketId={ticketId}
                        apiUrl={apiUrl}
                        depth={0}
                        onUpdated={onUpdated}
                    />
                ))}
            </div>

            <div className="tb-comment__new">
                <textarea
                    value={newComment}
                    onChange={(e) => setNewComment(e.target.value)}
                    placeholder={t('COMMENT_PLACEHOLDER')}
                    rows={3}
                />
                <button
                    type="button"
                    className="ticketboard-modal__btn ticketboard-modal__btn--save"
                    onClick={handleSubmit}
                    disabled={submitting || !newComment.trim()}
                >
                    {submitting ? t('SENDING') : t('ADD_COMMENT')}
                </button>
            </div>
        </div>
    );
};
