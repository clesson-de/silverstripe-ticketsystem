import React, { useCallback, useRef, useEffect } from 'react';

interface RichTextEditorProps {
    id?: string;
    value: string;
    onChange: (html: string) => void;
}

interface ToolbarButton {
    command: string;
    label: string;
    icon: string;
}

const TOOLBAR_BUTTONS: ToolbarButton[] = [
    { command: 'bold', label: 'Bold', icon: 'B' },
    { command: 'italic', label: 'Italic', icon: 'I' },
    { command: 'underline', label: 'Underline', icon: 'U' },
    { command: 'strikeThrough', label: 'Strikethrough', icon: 'S' },
    { command: 'insertUnorderedList', label: 'Bullet list', icon: '•' },
    { command: 'insertOrderedList', label: 'Numbered list', icon: '1.' },
    { command: 'removeFormat', label: 'Remove formatting', icon: '⊘' },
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
                        title={btn.label}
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
                aria-label="Description"
            />
        </div>
    );
};

