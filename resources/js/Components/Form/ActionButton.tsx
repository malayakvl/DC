import React, { ReactNode, ButtonHTMLAttributes } from 'react';

// Extending ButtonHTMLAttributes<HTMLButtonElement> allows all standard button props like onClick
interface ActionButtonProps extends ButtonHTMLAttributes<HTMLButtonElement> {
  className?: string;
  disabled?: boolean;
  children?: ReactNode;
  icon?: ReactNode;
  onClick?: React.MouseEventHandler<HTMLButtonElement>;
}
export default function ActionButton({
  className = '',
  disabled = false,
  children = null,
  icon = null,
  ...props
}: ActionButtonProps) {
  return (
    <button
      {...props}
      disabled={disabled}
      className={`inline-flex items-center justify-center h-[44px] rounded-[8px] text-sm text-white ${
        disabled
          ? 'inline-flex items-center justify-center h-[44px] gap-2 px-4 py-2.5 rounded-lg bg-gray-200 hover:bg-gray-200 text-white text-sm font-medium transition-colors shrink-0 '
          : 'inline-flex items-center justify-center gap-2 px-4 py-2.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-sm font-medium transition-colors shrink-0'
      } ${className}`}
    >
      {icon && <>{icon}</>}
      <span>{children}</span>
    </button>
  );
}
