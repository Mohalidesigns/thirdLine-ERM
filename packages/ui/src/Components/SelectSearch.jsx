import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { createPortal } from 'react-dom';

/** A list longer than this opens with a search box; a shorter one stays native. */
const SEARCHABLE_FROM = 9;

/** Rows drawn at once. The rest are reached by typing, which the footer says. */
const ROW_LIMIT = 200;

/**
 * Where the list may live. The Headless UI PANEL comes before its dialog root:
 * Headless treats everything outside the panel as an outside click and closes
 * the modal on it, its own root included.
 */
const HOSTS = '[id^="headlessui-dialog-panel"], [role="dialog"], dialog';

const isSearchable = (el) =>
    el instanceof HTMLSelectElement &&
    !el.multiple &&
    el.size <= 1 &&
    !el.disabled &&
    !el.hasAttribute('data-native-select') &&
    el.options.length >= SEARCHABLE_FROM;

const labelOf = (select) => {
    const labelled = select.getAttribute('aria-labelledby');
    return (
        select.getAttribute('aria-label') ||
        (labelled && document.getElementById(labelled)?.textContent) ||
        select.labels?.[0]?.textContent ||
        ''
    ).replace(/\*|\(required\)/g, '').trim();
};

const readOptions = (select) =>
    Array.from(select.options)
        .map((option, index) => ({
            el: option,
            value: option.value,
            index,
            label: option.text,
            group: option.parentElement instanceof HTMLOptGroupElement ? option.parentElement.label : null,
            disabled: option.disabled || option.parentElement?.disabled === true,
            hidden: option.hidden,
            placeholder: option.value === '',
        }))
        .filter((option) => !option.hidden);

/** Every word typed must appear, in any order, ignoring case and accents. */
const fold = (text) => text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

/**
 * Type-to-search for every long dropdown in the product.
 *
 * Mounted once (app.jsx). It does not replace the <select>: the native element
 * keeps its markup, label, styling, value and change handler, and this only
 * takes over OPENING it — a searchable list instead of the browser's own when
 * there are enough options to be worth searching. Choosing a row sets the
 * select's value and fires a real `change` event, so React handlers, Inertia
 * forms and uncontrolled selects all work unchanged, and a screen added
 * tomorrow gets it without importing anything.
 *
 * Opt out with `data-native-select`. Selects that commit on blur must: opening
 * the list moves focus to the search box.
 *
 * The list is portalled into the enclosing dialog when there is one, so a
 * modal's focus trap and outside-click rule treat it as their own.
 */
export default function SelectSearch() {
    const [select, setSelect] = useState(null);
    const [seed, setSeed] = useState('');
    const [opening, setOpening] = useState(0);

    useEffect(() => {
        const open = (el, text = '') => {
            setSeed(text);
            setOpening((n) => n + 1);
            setSelect(el);
        };

        const onMouseDown = (e) => {
            if (e.button !== 0 || !isSearchable(e.target)) return;
            e.preventDefault();
            e.target.focus({ preventScroll: true });
            const el = e.target;
            setSeed('');
            setOpening((n) => n + 1);
            setSelect((current) => (current === el ? null : el));
        };

        const onKeyDown = (e) => {
            if (!isSearchable(e.target) || e.defaultPrevented || e.isComposing) return;
            const opens = e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === ' ' || e.key === 'F4';
            const types = e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.metaKey && !e.altKey;
            if (!opens && !types) return;
            e.preventDefault();
            // Focused but scrolled away: bring it back, or the list has nowhere to hang.
            e.target.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            open(e.target, types ? e.key : '');
        };

        // Touch browsers open the native picker on tap rather than on mousedown.
        let touch = null;
        const onTouchStart = (e) => {
            touch = isSearchable(e.target) ? { x: e.touches[0].clientX, y: e.touches[0].clientY } : null;
        };
        const onTouchEnd = (e) => {
            if (!touch || !isSearchable(e.target)) return;
            const end = e.changedTouches[0];
            if (Math.hypot(end.clientX - touch.x, end.clientY - touch.y) > 10) return;
            e.preventDefault();
            open(e.target);
        };

        document.addEventListener('mousedown', onMouseDown, true);
        document.addEventListener('keydown', onKeyDown, true);
        document.addEventListener('touchstart', onTouchStart, { capture: true, passive: true });
        document.addEventListener('touchend', onTouchEnd, { capture: true, passive: false });
        return () => {
            document.removeEventListener('mousedown', onMouseDown, true);
            document.removeEventListener('keydown', onKeyDown, true);
            document.removeEventListener('touchstart', onTouchStart, { capture: true });
            document.removeEventListener('touchend', onTouchEnd, { capture: true });
        };
    }, []);

    if (!select) return null;

    return createPortal(
        <Panel key={opening} select={select} seed={seed} onClose={() => setSelect(null)} />,
        select.closest(HOSTS) ?? document.body,
    );
}

function Panel({ select, seed, onClose }) {
    const [query, setQuery] = useState(seed);
    const [active, setActive] = useState(0);
    const panel = useRef(null);
    const input = useRef(null);
    const list = useRef(null);

    const label = useMemo(() => labelOf(select), [select]);
    const options = useMemo(() => readOptions(select), [select]);
    const selectedIndex = select.selectedIndex;

    const matches = useMemo(() => {
        const words = fold(query).split(/\s+/).filter(Boolean);
        if (words.length === 0) return options;
        return options.filter((option) => {
            const text = fold(`${option.group ?? ''} ${option.label}`);
            return !option.placeholder && words.every((word) => text.includes(word));
        });
    }, [options, query]);

    const shown = matches.slice(0, ROW_LIMIT);

    // Open on the current choice; after typing, on the first match.
    useEffect(() => {
        const current = query.trim() === '' ? shown.findIndex((o) => o.index === selectedIndex) : -1;
        setActive(current >= 0 ? current : Math.max(0, shown.findIndex((o) => !o.disabled)));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [query]);

    useEffect(() => {
        list.current?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
    }, [active, query]);

    useLayoutEffect(() => {
        const place = () => {
            const el = panel.current;
            if (!el) return;
            if (!select.isConnected) {
                onClose();
                return;
            }
            const anchor = select.getBoundingClientRect();
            if (anchor.bottom < 0 || anchor.top > window.innerHeight) {
                onClose();
                return;
            }
            const width = Math.min(Math.max(anchor.width, 260), window.innerWidth - 16);
            const below = window.innerHeight - anchor.bottom - 12;
            const above = anchor.top - 12;
            const up = below < 260 && above > below;
            el.style.width = `${width}px`;
            el.style.maxHeight = `${Math.min(380, Math.max(160, up ? above : below))}px`;
            const left = Math.max(8, Math.min(anchor.left, window.innerWidth - width - 8));
            const top = up ? anchor.top - el.offsetHeight - 4 : anchor.bottom + 4;
            el.style.left = `${left}px`;
            el.style.top = `${top}px`;
            // Inside a transformed dialog `fixed` is relative to the dialog, not
            // the viewport: measure where it landed and take the error back out.
            const landed = el.getBoundingClientRect();
            el.style.left = `${left + (left - landed.left)}px`;
            el.style.top = `${top + (top - landed.top)}px`;
        };
        place();
        const onScroll = (e) => {
            if (!panel.current?.contains(e.target)) place();
        };
        window.addEventListener('resize', place);
        window.addEventListener('scroll', onScroll, true);
        return () => {
            window.removeEventListener('resize', place);
            window.removeEventListener('scroll', onScroll, true);
        };
    }, [select, shown.length]); // eslint-disable-line react-hooks/exhaustive-deps

    // Once, on opening: the caret goes after a seeded first character.
    useLayoutEffect(() => {
        input.current?.focus({ preventScroll: true });
        input.current?.setSelectionRange(seed.length, seed.length);
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    const close = () => {
        onClose();
        if (select.isConnected) select.focus({ preventScroll: true });
    };

    useEffect(() => {
        const outside = (e) => {
            // Another searchable select opens itself, in place of this one.
            if (panel.current?.contains(e.target) || isSearchable(e.target)) return;
            onClose();
        };
        document.addEventListener('mousedown', outside, true);
        document.addEventListener('touchstart', outside, true);
        return () => {
            document.removeEventListener('mousedown', outside, true);
            document.removeEventListener('touchstart', outside, true);
        };
    }, [select]); // eslint-disable-line react-hooks/exhaustive-deps

    const choose = (option) => {
        if (!option || option.disabled) return;
        // The select's options may have been re-rendered since the list opened:
        // find the chosen one again rather than trust its old position.
        const target =
            option.el.isConnected && option.el.closest('select') === select && option.el.value === option.value
                ? option.el
                : Array.from(select.options).find((o) => o.value === option.value && o.text === option.label);
        if (!target || !select.isConnected || select.disabled) {
            close();
            return;
        }
        if (select.selectedIndex !== target.index) {
            // React keeps its own record of a controlled select's value; setting
            // the index on the element and firing `change` is what a user does.
            select.selectedIndex = target.index;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        close();
    };

    const move = (step) => {
        let next = active;
        do {
            next += step;
        } while (shown[next]?.disabled);
        if (shown[next]) setActive(next);
    };

    const onKeyDown = (e) => {
        // Nothing typed here is the page's business: an Escape must not also
        // close the dialog behind, nor a Ctrl+Enter submit its form.
        e.stopPropagation();
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            move(e.key === 'ArrowDown' ? 1 : -1);
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (!e.nativeEvent.isComposing) choose(shown[active]);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            close();
        } else if (e.key === 'Tab') {
            close();
        }
    };

    const stop = (e) => e.stopPropagation();

    return (
        <div
            ref={panel}
            className="fixed z-[1000] flex flex-col overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xl"
            onKeyDown={onKeyDown}
            onMouseDown={stop}
            onPointerDown={stop}
            onTouchStart={stop}
            onClick={stop}
        >
            <div className="border-b border-gray-200 p-2">
                <input
                    ref={input}
                    type="text"
                    role="combobox"
                    aria-label={label ? `Search ${label}` : 'Search options'}
                    aria-expanded="true"
                    aria-controls="select-search-list"
                    aria-activedescendant={shown[active] ? `select-search-${shown[active].index}` : undefined}
                    aria-autocomplete="list"
                    autoComplete="off"
                    placeholder="Type to search…"
                    className="form-input w-full text-sm"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
            </div>
            <ul ref={list} id="select-search-list" role="listbox" aria-label={label || 'Options'} className="flex-1 overflow-y-auto py-1">
                {shown.map((option, position) => (
                    <OptionRow
                        key={option.index}
                        option={option}
                        heading={option.group !== null && option.group !== shown[position - 1]?.group ? option.group : null}
                        isActive={position === active}
                        isSelected={option.index === selectedIndex}
                        onHover={() => setActive(position)}
                        onChoose={() => choose(option)}
                    />
                ))}
            </ul>
            <p role="status" className={matches.length === 0 || matches.length > ROW_LIMIT ? 'border-t border-gray-100 px-3 py-2 text-xs text-gray-500' : 'sr-only'}>
                {matches.length === 0
                    ? 'No matches.'
                    : matches.length > ROW_LIMIT
                      ? `Showing ${ROW_LIMIT} of ${matches.length}. Keep typing to narrow the list.`
                      : `${matches.length} options`}
            </p>
        </div>
    );
}

function OptionRow({ option, heading, isActive, isSelected, onHover, onChoose }) {
    return (
        <>
            {heading !== null && (
                <li role="presentation" className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wider text-gray-500">
                    {heading}
                </li>
            )}
            <li
                id={`select-search-${option.index}`}
                role="option"
                aria-selected={isSelected}
                aria-disabled={option.disabled || undefined}
                data-active={isActive}
                onMouseMove={isActive ? undefined : onHover}
                onClick={onChoose}
                className={`flex cursor-pointer items-center justify-between gap-2 px-3 py-1.5 text-sm ${
                    option.disabled
                        ? 'cursor-not-allowed text-gray-400'
                        : isActive
                          ? 'bg-blue-50 text-[#1A365D]'
                          : option.placeholder
                            ? 'text-gray-500'
                            : 'text-gray-900'
                } ${isSelected ? 'font-semibold' : ''}`}
            >
                <span className="min-w-0 break-words">{option.label}</span>
                {isSelected && <span aria-hidden="true">✓</span>}
            </li>
        </>
    );
}
