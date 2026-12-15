import { Button } from '@/components/ui/button';
export function PrintButton() {
    return (
        <Button
            className="print:hidden"
            variant="outline"
            onClick={() => window.print()}
        >
            Print / Save PDF
        </Button>
    );
}
