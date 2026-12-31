import { cn } from '@/lib/utils';
import { AlertTriangle, CheckCircle2, Info, XCircle } from 'lucide-react';
import { ReactNode } from 'react';

export type AlertTone = 'info' | 'success' | 'warning' | 'danger';

const toneStyles: Record<AlertTone, { box: string; iconColor: string; Icon: typeof Info }> = {
    info: {
        box: 'border-[#B6D3CE] bg-[#E7F1EF] text-[#162220]',
        iconColor: 'text-[#0F5C58]',
        Icon: Info,
    },
    success: {
        box: 'border-[#B8DEC9] bg-[#ECFDF3] text-[#145336]',
        iconColor: 'text-[#1B6B46]',
        Icon: CheckCircle2,
    },
    warning: {
        box: 'border-[#EAC4AA] bg-[#FDF3EC] text-[#7A3511]',
        iconColor: 'text-[#C25E28]',
        Icon: AlertTriangle,
    },
    danger: {
        box: 'border-[#F3C2BE] bg-[#FEF3F2] text-[#912018]',
        iconColor: 'text-[#B42318]',
        Icon: XCircle,
    },
};

interface AlertBannerProps {
    tone?: AlertTone;
    title?: string;
    children: ReactNode;
    className?: string;
    role?: 'alert' | 'status';
}

export function AlertBanner({ tone = 'info', title, children, className, role }: AlertBannerProps) {
    const { box, iconColor, Icon } = toneStyles[tone];

    return (
        <div
            role={role ?? (tone === 'danger' || tone === 'warning' ? 'alert' : 'status')}
            className={cn('flex items-start gap-3 rounded-[12px] border px-4 py-3.5 text-[15px] leading-relaxed', box, className)}
        >
            <Icon className={cn('mt-0.5 size-5 shrink-0 stroke-[2]', iconColor)} aria-hidden="true" />
            <div className="min-w-0 flex-1">
                {title && <p className="font-semibold">{title}</p>}
                <div className={cn(title && 'mt-0.5')}>{children}</div>
            </div>
        </div>
    );
}
