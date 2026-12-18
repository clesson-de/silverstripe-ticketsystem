import React, { useCallback, useRef, useEffect } from 'react';
import { LabelKey, t } from '../labels';

interface RichTextEditorProps {
    id?: string;
    value: string;
    onChange: (html: string) => void;
}

interface ToolbarButton {
    command: string;
    label: LabelKey;
    icon: string;
}

const TOOLBAR_BUTTONS: ToolbarButton[] = [
    { command: 'bold', label: 'BOLD', icon: 'B' },
    { command: 'italic', label: 'ITALIC', icon: 'I' },
    { command: 'underline', label: 'UNDERLINE', icon: 'U' },
    { command: 'strikeThrough', label: 'STRIKETHROUGH', icon: 'S' },
    { command: 'insertUnorderedList', label: 'BULLET_LIST', icon: '•' },
    { command: 'insertOrderedList', label: 'NUMBERED_LIST', icon: '1.' },
    { command: 'removeFormat', label: 'REMOVE_FORMATTING', icon: '⊘' },
];

/**
 * A lightweight WYSIWYG rich text editor using contentEditable.
 */
export const RichTextEditor: React.FC<RichTextEditorProps> = ({ id, value, onChange }) => {
    const editorRef = useRef<HTMLDivElement>(null);
    const isInternalChange = useRef(false);

    // Set initial HTML content
    useEffect(() => {
        if (editorRef.current && !isInternalChange.current) {
            if (editorRef.current.innerHTML !== value) {
                editorRef.current.innerHTML = value;
            }
        }
    }, [value]);

    const handleInput = useCallback(() => {
        if (editorRef.current) {
            isInternalChange.current = true;
            onChange(editorRef.current.innerHTML);
            isInternalChange.current = false;
        }
    }, [onChange]);

    const execCommand = useCallback((command: string) => {
        document.execCommand(command, false);
        editorRef.current?.focus();
        handleInput();
    }, [handleInput]);

    return (
        <div className="ticketboard-rte">
            <div className="ticketboard-rte__toolbar">
                {TOOLBAR_BUTTONS.map((btn) => (
                    <button
                        key={btn.command}
                        type="button"
                        className="ticketboard-rte__btn"
                        title={t(btn.label)}
                        onMouseDown={(e) => {
                            e.preventDefault();
                            execCommand(btn.command);
                        }}
                    >
                        {btn.icon}
                    </button>
                ))}
            </div>
            <div
                id={id}
                ref={editorRef}
                className="ticketboard-rte__editor"
                contentEditable
                onInput={handleInput}
                role="textbox"
                aria-multiline="true"
                aria-label={t('DESCRIPTION')}
            />
        </div>
    );
};

