// Shared by Radix dialogs and alert dialogs. Callers can override defaults via cn.
export const modal = {
    overlay: 'fixed inset-0 z-50 bg-black/45 backdrop-blur-[2px] dark:bg-black/65 motion-safe:data-[state=open]:animate-in motion-safe:data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 duration-150',
    content: 'fixed left-1/2 top-1/2 z-50 grid w-full max-w-[calc(100%-2rem)] max-h-[90dvh] -translate-x-1/2 -translate-y-1/2 grid-cols-1 gap-4 overflow-y-auto rounded-xl border bg-background p-4 shadow-xl duration-150 motion-safe:data-[state=open]:animate-in motion-safe:data-[state=closed]:animate-out data-[state=open]:fade-in-0 data-[state=closed]:fade-out-0 data-[state=open]:zoom-in-98 data-[state=closed]:zoom-out-98',
    title: 'text-base font-semibold leading-snug tracking-tight wrap-anywhere',
    description: 'text-[13px] leading-normal text-muted-foreground wrap-anywhere',
    footer: '-mx-4 -mb-4 flex flex-col-reverse gap-2 border-t bg-muted/30 px-4 py-3 sm:flex-row sm:flex-wrap sm:justify-end',
};
