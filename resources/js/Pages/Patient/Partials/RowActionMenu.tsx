import React, { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link } from '@inertiajs/react';

export interface RowActionItem {
  key: string;
  label: string;
  href?: string;
  onClick?: () => void;
  icon: React.ReactNode;
  danger?: boolean;
  dividerBefore?: boolean;
}

interface RowActionMenuProps {
  items: RowActionItem[];
  ariaLabel?: string;
}

export default function RowActionMenu({
  items,
  ariaLabel = 'Більше дій',
}: RowActionMenuProps) {
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState<{ top: number; left: number } | null>(null);
  const buttonRef = useRef<HTMLButtonElement | null>(null);
  const menuRef = useRef<HTMLDivElement | null>(null);

  const MENU_WIDTH = 208; // w-52
  const GAP = 6;

  const updatePosition = () => {
    const btn = buttonRef.current;
    if (!btn) return;
    const rect = btn.getBoundingClientRect();
    const menuHeight = menuRef.current?.offsetHeight ?? 200;

    // Выравниваем правый край меню по правому краю кнопки
    let left = rect.right - MENU_WIDTH;
    left = Math.max(12, Math.min(left, window.innerWidth - MENU_WIDTH - 12));

    // Если снизу не хватает места — открываем вверх от кнопки
    const spaceBelow = window.innerHeight - rect.bottom;
    const openUpward = spaceBelow < menuHeight + GAP && rect.top > menuHeight + GAP;

    const top = openUpward
      ? rect.top - menuHeight - GAP
      : rect.bottom + GAP;

    setCoords({ top, left });
  };

  useLayoutEffect(() => {
    if (!open) return;
    updatePosition();
  }, [open]);

  useEffect(() => {
    if (!open) return;

    const handleClickOutside = (e: MouseEvent) => {
      const target = e.target as Node;
      if (
        !buttonRef.current?.contains(target) &&
        !menuRef.current?.contains(target)
      ) {
        setOpen(false);
      }
    };

    const handleKeyDown = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setOpen(false);
        buttonRef.current?.focus();
      }
    };

    const handleScrollOrResize = () => {
      setOpen(false);
    };

    document.addEventListener('mousedown', handleClickOutside);
    document.addEventListener('keydown', handleKeyDown);
    window.addEventListener('scroll', handleScrollOrResize, true);
    window.addEventListener('resize', handleScrollOrResize);

    return () => {
      document.removeEventListener('mousedown', handleClickOutside);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('scroll', handleScrollOrResize, true);
      window.removeEventListener('resize', handleScrollOrResize);
    };
  }, [open]);

  const handleSelect = (item: RowActionItem) => {
    setOpen(false);
    item.onClick?.();
  };

  return (
    <>
      <button
        ref={buttonRef}
        type="button"
        aria-expanded={open}
        aria-haspopup="menu"
        aria-label={ariaLabel}
        title={ariaLabel}
        onClick={() => setOpen((prev) => !prev)}
        className={`p-1.5 rounded-lg transition-colors ${
          open
            ? 'bg-slate-200 text-slate-900'
            : 'bg-slate-100 text-slate-700 hover:bg-slate-200 hover:text-slate-900'
        }`}
      >
        <svg className="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
          <path d="M10 3a1.5 1.5 0 110 3 1.5 1.5 0 010-3zM10 8.5a1.5 1.5 0 110 3 1.5 1.5 0 010-3zM11.5 15.5a1.5 1.5 0 10-3 0 1.5 1.5 0 003 0z" />
        </svg>
      </button>

      {open &&
        coords &&
        createPortal(
          <div
            ref={menuRef}
            role="menu"
            style={{ top: `${coords.top}px`, left: `${coords.left}px`, width: `${MENU_WIDTH}px` }}
            className="fixed bg-white rounded-xl border border-slate-200 shadow-lg py-1.5 z-[9999]"
          >
            {items.map((item) => {
              const itemClasses = `w-full flex items-center gap-2.5 px-3.5 py-2 text-xs font-medium transition-colors text-left ${
                item.danger
                  ? 'text-rose-600 hover:bg-rose-50'
                  : 'text-slate-700 hover:bg-slate-50'
              }`;

              const iconClasses = item.danger
                ? 'w-4 h-4 text-rose-600 shrink-0'
                : 'w-4 h-4 text-slate-400 shrink-0';

              return (
                <React.Fragment key={item.key}>
                  {item.dividerBefore && <div className="border-t border-slate-100 my-1" />}

                  {item.href ? (
                    <Link
                      href={item.href}
                      role="menuitem"
                      onClick={() => handleSelect(item)}
                      className={itemClasses}
                    >
                      <span className={iconClasses}>{item.icon}</span>
                      <span>{item.label}</span>
                    </Link>
                  ) : (
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => handleSelect(item)}
                      className={itemClasses}
                    >
                      <span className={iconClasses}>{item.icon}</span>
                      <span>{item.label}</span>
                    </button>
                  )}
                </React.Fragment>
              );
            })}
          </div>,
          document.body
        )}
    </>
  );
}