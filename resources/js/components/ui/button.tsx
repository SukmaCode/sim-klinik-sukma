import { Slot } from '@radix-ui/react-slot';
import { cva, type VariantProps } from 'class-variance-authority';
import * as React from 'react';

import { cn } from '@/lib/utils';

const buttonVariants = cva(
    'inline-flex min-h-[44px] items-center justify-center gap-2 whitespace-nowrap rounded-sm text-base font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#0F5C58] disabled:pointer-events-none disabled:opacity-55 active:translate-y-[0.5px] [&_svg]:pointer-events-none [&_svg]:size-4 [&_svg]:shrink-0',
    {
        variants: {
            variant: {
                default: 'bg-[#0F5C58] text-white hover:bg-[#0B4946]',
                destructive: 'bg-[#B42318] text-white hover:bg-[#912018]',
                outline: 'border border-[#9FB2AE] bg-white text-[#162220] hover:bg-[#E7F1EF]',
                secondary: 'bg-[#E7F1EF] text-[#0F5C58] hover:bg-[#D5E6E3]',
                ghost: 'text-[#162220] hover:bg-[#E7F1EF]',
                link: 'min-h-0 px-0 text-[#0F5C58] underline-offset-4 hover:underline',
            },
            size: {
                default: 'min-h-[40px] px-4 py-2.5 text-xs',
                sm: 'min-h-[40px] px-3 py-2 text-sm',
                lg: 'min-h-[48px] px-6 py-3 text-lg',
                icon: 'h-11 w-11',
            },
        },
        defaultVariants: {
            variant: 'default',
            size: 'default',
        },
    },
);

export interface ButtonProps extends React.ButtonHTMLAttributes<HTMLButtonElement>, VariantProps<typeof buttonVariants> {
    asChild?: boolean;
}

const Button = React.forwardRef<HTMLButtonElement, ButtonProps>(({ className, variant, size, asChild = false, ...props }, ref) => {
    const Comp = asChild ? Slot : 'button';
    return <Comp className={cn(buttonVariants({ variant, size, className }))} ref={ref} {...props} />;
});
Button.displayName = 'Button';

export { Button, buttonVariants };
