// Shared by Radix dialogs and alert dialogs. Callers can override defaults via cn.
export const modal = {
    overlay: 'fixed inset-0 z-50 bg-slate-950/35 backdrop-blur-[3px] dark:bg-black/60 motion-safe:data-[state=open]:animate-in motion-safe:data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 duration-150',
    content: 'fixed left-1/2 top-1/2 z-50 grid w-full max-w-[calc(100%-2rem)] max-h-[90dvh] -translate-x-1/2 -translate-y-1/2 grid-cols-1 gap-5 overflow-y-auto rounded-2xl border border-foreground/10 bg-background p-5 shadow-[0_20px_60px_-12px_rgb(0_0_0/0.25),0_4px_12px_rgb(0_0_0/0.06)] duration-150 motion-safe:data-[state=open]:animate-in motion-safe:data-[state=closed]:animate-out data-[state=open]:fade-in-0 data-[state=closed]:fade-out-0 data-[state=open]:zoom-in-98 data-[state=closed]:zoom-out-98',
    title: 'text-lg font-semibold leading-snug tracking-tight wrap-anywhere',
    description: 'text-sm leading-5 text-muted-foreground wrap-anywhere',
    footer: '-mx-5 -mb-5 flex flex-col-reverse gap-2 border-t bg-muted/40 px-5 py-4 sm:flex-row sm:flex-wrap sm:justify-end',
};
