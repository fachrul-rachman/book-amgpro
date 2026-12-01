import { AlertDialog as DialogPrimitive } from 'radix-ui';
import * as React from 'react';

import { cn } from '@/lib/utils';

function AlertDialog(
    props: React.ComponentProps<typeof DialogPrimitive.Root>,
) {
    return <DialogPrimitive.Root data-slot="alert-dialog" {...props} />;
}

/** The confirmation box: a dimmed backdrop, a centred card, and focus kept inside until it is answered. */
function AlertDialogContent({
    className,
    ...props
}: React.ComponentProps<typeof DialogPrimitive.Content>) {
    return (
        <DialogPrimitive.Portal>
            <DialogPrimitive.Overlay className="fixed inset-0 z-50 bg-slate-900/50" />
            <DialogPrimitive.Content
                data-slot="alert-dialog-content"
                className={cn(
                    'panel fixed top-1/2 left-1/2 z-50 w-[calc(100vw-2rem)] max-w-md -translate-x-1/2 -translate-y-1/2 space-y-4 p-6 outline-none',
                    className,
                )}
                {...props}
            />
        </DialogPrimitive.Portal>
    );
}

function AlertDialogTitle({
    className,
    ...props
}: React.ComponentProps<typeof DialogPrimitive.Title>) {
    return (
        <DialogPrimitive.Title
            className={cn('text-lg font-semibold', className)}
            {...props}
        />
    );
}

function AlertDialogDescription({
    className,
    ...props
}: React.ComponentProps<typeof DialogPrimitive.Description>) {
    return (
        <DialogPrimitive.Description
            className={cn('text-sm text-muted-foreground', className)}
            {...props}
        />
    );
}

const AlertDialogCancel = DialogPrimitive.Cancel;

export {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogTitle,
};
