import { cn } from '@/lib/utils';
import { ReactNode } from 'react';

export type StatusTone = 'neutral' | 'teal' | 'success' | 'warning' | 'danger';

const toneClasses: Record<StatusTone, string> = {
    neutral: 'border-[#D5DFDC] bg-[#F1F5F3] text-[#334340]',
    teal: 'border-[#B6D3CE] bg-[#E7F1EF] text-[#0B4946]',
    success: 'border-[#B8DEC9] bg-[#ECFDF3] text-[#145336]',
    warning: 'border-[#EAC4AA] bg-[#FDF3EC] text-[#8C3F16]',
    danger: 'border-[#F3C2BE] bg-[#FEF3F2] text-[#912018]',
};

interface StatusTagProps {
    tone?: StatusTone;
    children: ReactNode;
    className?: string;
}

export function StatusTag({ tone = 'neutral', children, className }: StatusTagProps) {
    return (
        <span
            className={cn(
                'inline-flex items-center rounded-[6px] border px-2.5 py-1 text-[13px] leading-none font-semibold whitespace-nowrap',
                toneClasses[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}
