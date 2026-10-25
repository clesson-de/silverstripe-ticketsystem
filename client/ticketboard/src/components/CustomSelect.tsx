import React, { useCallback, useEffect, useRef, useState } from 'react';

interface CustomSelectOption {
    value: string | number;
    label: string;
}

interface CustomSelectProps {
    options: CustomSelectOption[];
    value: string | number;
    onChange: (value: string | number) => void;
    id?: string;
    className?: string;
}

/**
 * A custom select that looks like plain text with a dropdown arrow.
 */
export const CustomSelect: React.FC<CustomSelectProps> = ({ options, value, onChange, id, className }) => {
    const [open, setOpen] = useState(false);
    const ref = useRef<HTMLDivElement>(null);

    const selected = options.find((o) => String(o.value) === String(value));

    const handleToggle = useCallback(() => setOpen((prev) => !prev), []);

    const handleSelect = useCallback(
        (optValue: string | number) => {
            onChange(optValue);
            setOpen(false);
        },
        [onChange]
    );

    // Close on outside click
    useEffect(() => {
        const handleClickOutside = (e: MouseEvent) => {
            if (ref.current && !ref.current.contains(e.target as Node)) {
                setOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        return () => document.removeEventListener('mousedown', handleClickOutside);
    }, []);

    // Close on Escape
    useEffect(() => {
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setOpen(false);
        };

        document.addEventListener('keydown', handleKeyDown);
        return () => document.removeEventListener('keydown', handleKeyDown);
    }, []);

    return (
        <div className={`tb-custom-select ${className ?? ''}`.trim()} ref={ref} id={id}>
            <button
                type="button"
                className={`tb-custom-select__trigger ${open ? 'tb-custom-select__trigger--open' : ''}`}
                onClick={handleToggle}
                aria-haspopup="listbox"
                aria-expanded={open}
            >
                <span className="tb-custom-select__label">{selected?.label ?? '—'}</span>
                <span className="tb-custom-select__arrow">▾</span>
            </button>

            {open && (
                <ul className="tb-custom-select__list" role="listbox">
                    {options.map((opt) => (
                        <li
                            key={opt.value}
                            role="option"
                            aria-selected={String(opt.value) === String(value)}
                            className={`tb-custom-select__item ${String(opt.value) === String(value) ? 'tb-custom-select__item--active' : ''}`}
                            onMouseDown={() => handleSelect(opt.value)}
                        >
                            {opt.label}
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
};

