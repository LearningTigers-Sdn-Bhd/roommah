import AppLogoIcon from '@/components/app/app-logo-icon';
export default function AppLogo({ portal }: { portal: string }) {
    return (
        <>
            <span className="grid size-8 shrink-0 place-items-center rounded-lg bg-sidebar-primary text-sidebar-primary-foreground">
                <AppLogoIcon className="size-5" />
            </span>
            <span className="grid min-w-0 text-left leading-tight">
                <span className="font-semibold">Roommah</span>
                <span className="truncate text-xs text-muted-foreground">
                    {portal}
                </span>
            </span>
        </>
    );
}
